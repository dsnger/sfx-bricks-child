<?php

declare(strict_types=1);

// HTTP adapter for the updater tests. Like WP_Http::request it merges the caller's
// arguments over the defaults and runs every registered http_request_args filter,
// then records the EFFECTIVE url and arguments and returns a canned response from
// $http_responder (callable(string $url, array $args): array|WP_Error).
// Global namespace on purpose: the updater calls these as WordPress core functions.

$http_filters = [];
$http_log = [];
$http_responder = null;
$http_temp_files = [];

register_shutdown_function(static function (): void {
    foreach ($GLOBALS['http_temp_files'] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
});

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        public function __construct(private string $code = '', private string $message = '', private $data = null)
        {
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
        public function get_error_messages(): array { return [$this->message]; }
        public function get_error_data() { return $this->data; }
    }
}

/** Case-insensitive like Requests' CaseInsensitiveDictionary, which wp_remote_retrieve_headers() returns. */
class Http_Stub_Headers implements ArrayAccess
{
    private array $data = [];
    public function __construct(array $headers)
    {
        foreach ($headers as $k => $v) {
            $this->data[strtolower($k)] = $v;
        }
    }
    public function offsetExists($k): bool { return isset($this->data[strtolower($k)]); }
    public function offsetGet($k): mixed { return $this->data[strtolower($k)] ?? null; }
    public function offsetSet($k, $v): void { $this->data[strtolower($k)] = $v; }
    public function offsetUnset($k): void { unset($this->data[strtolower($k)]); }
    public function getAll(): array { return $this->data; }
}

function http_stub_response(int $code, string $body = '', array $headers = []): array
{
    return ['response' => ['code' => $code, 'message' => 'Status ' . $code], 'headers' => new Http_Stub_Headers($headers), 'body' => $body];
}

function add_filter(string $hook, $callback, $priority = 10, $accepted_args = 1): bool
{
    $GLOBALS['http_filters'][$hook][] = [$callback, $accepted_args];
    return true;
}

function http_stub_request(string $fn, string $url, array $args)
{
    $defaults = [
        'method' => 'GET', 'timeout' => 5, 'redirection' => 5, 'httpversion' => '1.0',
        'user-agent' => 'WordPress/6.7; https://x.test', 'reject_unsafe_urls' => false, 'blocking' => true,
        'headers' => [], 'cookies' => [], 'body' => null, 'compress' => false, 'decompress' => true,
        'sslverify' => true, 'stream' => false, 'filename' => null, 'limit_response_size' => null,
    ];
    $r = array_merge($defaults, $args);
    foreach ($GLOBALS['http_filters']['http_request_args'] ?? [] as [$callback, $accepted]) {
        $r = $accepted >= 2 ? $callback($r, $url) : $callback($r);
    }
    $GLOBALS['http_log'][] = ['fn' => $fn, 'url' => $url, 'args' => $r];
    $responder = $GLOBALS['http_responder'];
    return $responder ? $responder($url, $r) : new WP_Error('http_request_failed', 'no canned response');
}

function wp_remote_get($url, $args = [])
{
    return http_stub_request('wp_remote_get', $url, $args);
}

function wp_safe_remote_get($url, $args = [])
{
    $args['reject_unsafe_urls'] = true;
    return http_stub_request('wp_safe_remote_get', $url, $args);
}

function wp_tempnam($filename = ''): string
{
    $file = tempnam(sys_get_temp_dir(), 'sfx-upd-');
    $GLOBALS['http_temp_files'][] = $file;
    return $file;
}

/** As core's download_url(): a non-200 is http_404 with the response message and up to 1 KB of body as data. */
function download_url($url, $timeout = 300, $signature_verification = false)
{
    $tmp = wp_tempnam($url);
    $response = wp_safe_remote_get($url, ['timeout' => $timeout, 'stream' => true, 'filename' => $tmp]);
    if (is_wp_error($response)) {
        unlink($tmp);
        return $response;
    }
    $code = wp_remote_retrieve_response_code($response);
    if ($code !== 200) {
        unlink($tmp);
        return new WP_Error('http_404', trim(wp_remote_retrieve_response_message($response)), ['code' => $code, 'body' => substr(wp_remote_retrieve_body($response), 0, 1024)]);
    }
    file_put_contents($tmp, wp_remote_retrieve_body($response));
    return $tmp;
}

function is_wp_error($thing): bool { return $thing instanceof WP_Error; }
function wp_remote_retrieve_response_code($r) { return is_wp_error($r) || !isset($r['response']['code']) ? '' : $r['response']['code']; }
function wp_remote_retrieve_response_message($r): string { return is_wp_error($r) ? '' : (string) ($r['response']['message'] ?? ''); }
function wp_remote_retrieve_body($r): string { return is_wp_error($r) ? '' : (string) ($r['body'] ?? ''); }
function wp_remote_retrieve_headers($r) { return is_wp_error($r) ? [] : $r['headers']; }
function wp_remote_retrieve_header($r, string $name)
{
    return !is_wp_error($r) && isset($r['headers'][$name]) ? $r['headers'][$name] : '';
}
