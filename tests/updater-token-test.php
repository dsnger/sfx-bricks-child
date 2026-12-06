<?php

declare(strict_types=1);

// UpdaterToken: storage, encryption, revision, authoritative read and the form handler.

namespace SFX {
    // Sealing failure on demand (AC-13); otherwise the real libsodium call.
    function sodium_crypto_secretbox(string $m, string $n, string $k): string
    {
        if ($GLOBALS['t_seal_throw'] ?? false) {
            throw new \SodiumException('no sodium');
        }
        return \sodium_crypto_secretbox($m, $n, $k);
    }
}

namespace {
    define('ABSPATH', dirname(__DIR__) . '/');

    $failures = 0;
    function check(bool $ok, string $name): void
    {
        global $failures;
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . "\n";
        $failures += $ok ? 0 : 1;
    }

    // Separate stores: the "database" the wpdb stub reads, and the cache get_site_option reads first.
    $db = [];
    $cache = [];
    $notoptions = [];
    $t_logged = [];
    $t_redirect = null;
    $t_transient_deleted = 0;
    $t_multisite = false;
    $t_caps = ['manage_options' => true, 'manage_network_options' => true];
    $t_fail_write = false;
    $t_fail_read = false;
    $t_throw_write = false;
    $t_autoload = [];

    class Redirected extends Exception {}

    class FakeWpdb
    {
        public $options = 'wp_options';
        public $sitemeta = 'wp_sitemeta';
        public $last_error = '';
        public $queries = [];
        public $show_errors = false;
        public $suppress = false;
        public function suppress_errors($s = true)
        {
            $old = $this->suppress;
            $this->suppress = $s;
            return $old;
        }
        // Like core print_error(): log unless suppressed, echo when shown.
        public function print_error(string $query): void
        {
            if ($this->suppress) {
                return;
            }
            $GLOBALS['t_logged'][] = 'WordPress database error for query ' . $query;
            if ($this->show_errors) {
                echo 'WordPress database error ' . $query;
            }
        }
        public function prepare(string $sql, ...$args): string
        {
            return json_encode([$sql, $args]);
        }
        public function get_var(string $q)
        {
            global $db, $t_fail_read;
            $this->last_error = '';
            if ($t_fail_read) {
                $this->last_error = 'gone away';
                return null;
            }
            [$sql, $args] = json_decode($q, true);
            $layout = strpos($sql, 'sitemeta') !== false ? 'm' : 'o';
            $this->queries[] = [$sql, $args];
            $value = $db[$layout . ':' . $args[0]] ?? null;
            if (strpos($sql, 'SELECT COUNT(*)') === 0) {
                return $value === null ? '0' : '1';
            }
            // Like wpdb: an empty value reads as null too.
            return $value === '' ? null : $value;
        }
    }
    $wpdb = new FakeWpdb();

    function t_key(string $k): string
    {
        global $t_multisite;
        return ($t_multisite ? 'm:' : 'o:') . $k;
    }
    function is_multisite(): bool { global $t_multisite; return $t_multisite; }
    function get_current_network_id(): int { return 1; }
    function get_main_site_id(): int { return 1; }
    function get_site_option(string $k, $default = false)
    {
        global $cache, $notoptions;
        if (isset($notoptions[$k])) {
            return $default;
        }
        return array_key_exists($k, $cache) ? $cache[$k] : $default;
    }
    function update_site_option(string $k, $v): bool
    {
        global $db, $cache, $notoptions, $wpdb, $t_fail_write, $t_throw_write, $t_autoload, $t_multisite;
        // Like core 6.1: on a single site update_network_option() stores through add_option/update_option with autoload 'no'.
        if (!$t_multisite) {
            $t_autoload[$k] = 'no';
        }
        if ($k === 'sfx_github_updater_token') {
            if ($t_throw_write) {
                throw new RuntimeException('boom');
            }
            if ($t_fail_write) {
                $wpdb->print_error('INSERT INTO x VALUES (' . serialize($v) . ')');
                return false;
            }
        }
        $db[t_key($k)] = serialize($v);
        $cache[$k] = $v;
        unset($notoptions[$k]);
        return true;
    }
    function delete_site_option(string $k): bool
    {
        global $db, $cache, $wpdb, $t_fail_write;
        if ($k === 'sfx_github_updater_token' && $t_fail_write) {
            $wpdb->print_error('DELETE FROM x');
            return false;
        }
        unset($db[t_key($k)], $cache[$k]);
        return true;
    }
    function maybe_unserialize($v) { return @unserialize($v); }
    function delete_site_transient(string $k): bool { global $t_transient_deleted; $t_transient_deleted++; return true; }
    function current_user_can(string $c): bool { global $t_caps; return $t_caps[$c] ?? false; }
    function wp_unslash($v) { return $v; }
    function wp_verify_nonce($n, string $action) { return $n === 'good:' . $action ? 1 : false; }
    function admin_url(string $p): string { return 'https://x.test/wp-admin/' . $p; }
    function get_admin_url(int $id, string $p): string { return 'https://net.test/wp-admin/' . $p; }
    function add_query_arg(string $k, string $v, string $url): string { return $url . '&' . $k . '=' . $v; }
    function wp_safe_redirect(string $url): bool { global $t_redirect; $t_redirect = $url; throw new Redirected(); }
    function __(string $text, string $domain = 'default'): string { return $text; }
    function wp_salt(string $scheme = 'auth'): string { return $GLOBALS['t_salt']; }
    $t_salt = 'test-auth-salt';
    $t_seal_throw = false;

    require __DIR__ . '/support/updater-envelope.php';
    require dirname(__DIR__) . '/inc/UpdaterStatus.php';
    require dirname(__DIR__) . '/inc/UpdaterToken.php';

    use SFX\UpdaterToken as T;
    use SFX\UpdaterStatus as S;

    function reset_state(bool $multisite = false): void
    {
        global $db, $cache, $notoptions, $t_logged, $t_redirect, $t_transient_deleted, $t_multisite, $t_caps,
            $t_fail_write, $t_fail_read, $t_throw_write, $t_autoload, $wpdb, $t_salt, $t_seal_throw;
        $t_salt = 'test-auth-salt';
        $t_seal_throw = false;
        $db = $cache = $notoptions = $t_logged = $t_autoload = [];
        $t_redirect = null;
        $t_transient_deleted = 0;
        $t_multisite = $multisite;
        $t_caps = ['manage_options' => !$multisite, 'manage_network_options' => $multisite];
        $t_fail_write = $t_fail_read = $t_throw_write = false;
        $wpdb->suppress = false;
        $wpdb->show_errors = false;
        $wpdb->last_error = '';
        $wpdb->queries = [];
        $_POST = [];
    }
    /** Post a request; returns the sfx_token_result value (or 'none' if no redirect). */
    function post(array $fields, bool $nonce = true): string
    {
        global $t_redirect;
        $_POST = ['sfx_github_updater_token_action' => '1'] + $fields;
        if ($nonce) {
            $_POST['_wpnonce'] = 'good:' . T::nonce_action();
        }
        $t_redirect = null;
        try {
            T::handle_post();
        } catch (Redirected $e) {
        }
        return $t_redirect === null ? 'none' : substr($t_redirect, strrpos($t_redirect, '=') + 1);
    }
    function save(string $token): string { return post(['sfx_github_updater_token_input' => $token]); }
    function del(): string { return post(['sfx_github_updater_token_delete' => '1']); }

    $A = 'github_pat_' . str_repeat('a', 40);
    $B = 'github_pat_' . str_repeat('b', 40);

    // exact columns per layout
    reset_state();
    T::revision_fresh();
    check($wpdb->queries[0][0] === 'SELECT option_value FROM wp_options WHERE option_name = %s' && $wpdb->queries[0][1] === ['sfx_github_updater_token'], 'single-site query uses option_name/option_value');
    reset_state(true);
    T::revision_fresh();
    check($wpdb->queries[0][0] === 'SELECT meta_value FROM wp_sitemeta WHERE meta_key = %s AND site_id = %d' && $wpdb->queries[0][1] === ['sfx_github_updater_token', 1], 'multisite query uses meta_key/meta_value/site_id and binds the network id');

    // save_valid_token
    reset_state();
    S::record('auth', 401, 'x');
    check(save($A) === 'saved', 'save_valid_token: result saved');
    $row = unserialize($db['o:sfx_github_updater_token']);
    check(array_keys($row) === ['v', 'kid', 'nonce', 'cipher', 'revision'] && preg_match('/^[0-9a-f]{16}$/', $row['revision']) === 1, 'save_valid_token: db holds the envelope and a 16-hex revision');
    $leak = 0;
    foreach ([0, 10, 20, 30, 40] as $i) {
        $leak += substr_count($db['o:sfx_github_updater_token'], substr($A, $i, 8));
    }
    check($leak === 0, 'AC-12: stored row holds no 8-character slice of the token');
    check(T::get() === $A && T::revision() === $row['revision'], 'get/revision read the stored record');
    check($t_transient_deleted === 1 && S::last_failure() === null && S::blocking_rejection('x') === null, 'clear_on_confirmed_change: saved clears status and transient');
    check(strpos($t_redirect, 'https://x.test/wp-admin/themes.php?page=theme-updater-debug') === 0 && strpos($t_redirect, 'github_pat') === false, 'redirect targets the updater page without the token');

    // replace / same / delete-then-save
    $r1 = T::revision_fresh();
    check(save($B) === 'saved' && T::revision_fresh() !== $r1, 'replace_changes_revision');
    $r2 = T::revision_fresh();
    $transients = $t_transient_deleted;
    check(save($B) === 'unchanged' && T::revision_fresh() === $r2 && $t_transient_deleted === $transients, 'save_same_token_unchanged: revision kept, no clear');
    S::record('auth', 401, T::revision());
    check(del() === 'deleted' && T::revision_fresh() === 'none', 'delete: result deleted, fresh read none');
    check(S::last_failure() === null && get_site_option(S::REJECTION_OPTION, false) === false, 'delete clears both status options');
    check($t_transient_deleted === $transients + 1, 'clear_on_confirmed_change: deleted clears transient');
    check(T::revision() === 'none' && T::get() === '', 'absent token: revision none, get empty');
    check(save($B) === 'saved' && !in_array(T::revision_fresh(), [$r1, $r2, 'none'], true), 'delete_then_save_new_revision');

    // autoload: a single-site save goes through the network option API, which stores autoload 'no'
    reset_state();
    save($A);
    check(($t_autoload['sfx_github_updater_token'] ?? '') === 'no', 'single-site first save stores autoload no');
    reset_state(true);
    save($A);
    check(!isset($t_autoload['sfx_github_updater_token']) && isset($db['m:sfx_github_updater_token']), 'multisite save uses network option API');

    // malformed_row: a present row the normal read cannot use reads as 'none' both ways, and a save repairs it
    foreach ([false, true] as $multi) {
        foreach (['string' => 'plain-string', 'array without revision' => ['token' => $A], 'array without token' => ['revision' => 'r'], 'v0.44.0 plain record' => ['token' => $A, 'revision' => 'r']] as $kind => $raw) {
            $label = ($multi ? 'multisite' : 'single') . ", {$kind}";
            reset_state($multi);
            update_site_option(T::OPTION, $raw);
            check(T::revision() === 'none' && T::revision_fresh() === 'none' && T::get() === '', "malformed_row ({$label}): revision and revision_fresh both none, no token");
            check(save($B) === 'saved' && T::get() === $B && T::revision_fresh() === T::revision(), "malformed_row ({$label}): form save repairs it");
        }
    }
    reset_state();
    $_POST = ['sfx_github_updater_token_action' => '1', 'sfx_github_updater_token_input' => $A, '_wpnonce' => ['x']];
    try { T::handle_post(); } catch (Redirected $e) {}
    check(substr($t_redirect, -6) === 'denied', 'array nonce is denied without notice');

    // input rejection
    foreach ([['', 'empty'], ['   ', 'empty'], ['abc', 'invalid'], ['ghp_' . str_repeat('x', 10), 'invalid'],
              [str_repeat('a', 256), 'invalid'], [str_repeat('a', 10) . ' ' . str_repeat('a', 20), 'invalid']] as [$in, $want]) {
        reset_state();
        $res = save($in);
        check($res === $want && $db === [] && ($in === '' || trim($in) === '' || strpos($t_redirect, rawurlencode($in)) === false), "input rejected ({$want}): " . strlen($in) . ' chars');
    }
    reset_state();
    check(save("  {$A}\n") === 'saved' && T::get() === $A, 'input is trimmed');

    // denied
    reset_state();
    $t_caps['manage_options'] = false;
    check(save($A) === 'denied' && $db === [], 'denied_without_capability');
    reset_state();
    check(post(['sfx_github_updater_token_input' => $A], false) === 'denied' && $db === [], 'denied_without_nonce');
    $_POST = ['sfx_github_updater_token_action' => '1', 'sfx_github_updater_token_input' => $A, '_wpnonce' => 'good:other'];
    try { T::handle_post(); } catch (Redirected $e) {}
    check(substr($t_redirect, -6) === 'denied' && $db === [], 'denied_with_foreign_nonce');
    reset_state();
    S::record('auth', 401, 'x');
    $_POST = ['sfx_github_updater_token_delete' => '1', '_wpnonce' => 'good:' . T::nonce_action()];
    T::handle_post();
    check($t_redirect === null && S::last_failure() !== null, 'request without action field is ignored');

    // multisite
    reset_state(true);
    $t_caps['manage_network_options'] = false;
    $t_caps['manage_options'] = true;
    check(T::capability() === 'manage_network_options' && save($A) === 'denied', 'multisite_needs_network_cap: manage_options denied');
    $t_caps['manage_network_options'] = true;
    check(save($A) === 'saved' && isset($db['m:sfx_github_updater_token']) && strpos($t_redirect, 'https://net.test/') === 0, 'multisite_needs_network_cap: network cap saves (sitemeta, main site url)');

    // failed write / delete reported, never leaks, flag restored
    foreach ([false, true] as $multi) {
        $label = $multi ? 'multisite' : 'single';
        reset_state($multi);
        $wpdb->show_errors = true;
        $t_fail_write = true;
        $wpdb->suppress = false;
        S::record('auth', 401, 'x');
        ob_start();
        $res = save($A);
        $out = ob_get_clean();
        check($res === 'failed' && S::last_failure() !== null && $t_transient_deleted === 0, "failed_write ({$label}): first save failed, no clear");
        check(strpos(implode("\n", $t_logged) . $out, 'aaaaaaaa') === false && $wpdb->suppress === false, "failed_write_does_not_leak ({$label}): no secret in log/output, suppress restored");
        $t_fail_write = false;
        save($A);
        $t_fail_write = true;
        ob_start();
        $res = save($B);
        $out = ob_get_clean();
        check($res === 'failed' && T::get() === $A && strpos(implode("\n", $t_logged) . $out, 'bbbbbbbb') === false, "failed replacement ({$label}): old token stays, no leak");
        $wpdb->suppress = true;
        save($B);
        check($wpdb->suppress === true, "suppress_errors restored to previous true ({$label})");
        $wpdb->suppress = false;
        $t_fail_write = false;
        $t_throw_write = true;
        check(save($B) === 'failed' && $wpdb->suppress === false, "write throwing: failed, suppress restored ({$label})");
        $t_throw_write = false;
        $t_fail_write = true;
        S::record('auth', 401, 'x');
        $transients = $t_transient_deleted;
        check(del() === 'failed' && S::last_failure() !== null && $t_transient_deleted === $transients, "failed_delete_reported ({$label}): no clear");
        $t_fail_write = false;

        // failed read-back after a delete that did not take effect
        reset_state($multi);
        save($A);
        $transients = $t_transient_deleted;
        $t_fail_write = true;
        $t_fail_read = true;
        S::record('auth', 401, 'x');
        check(del() === 'failed' && S::last_failure() !== null && $t_transient_deleted === $transients && T::get() === $A, "failed_read_back_is_failure ({$label})");
        check(T::revision_fresh() === null, "revision_fresh returns null on failed query ({$label})");
    }

    // fresh read ignores primed caches
    foreach ([false, true] as $multi) {
        $label = $multi ? 'multisite' : 'single';
        reset_state($multi);
        $notoptions['sfx_github_updater_token'] = true;
        $db[t_key('sfx_github_updater_token')] = serialize(t_envelope($A, 'rev1'));
        check(T::revision() === 'none' && T::revision_fresh() === 'rev1', "fresh_read_ignores_primed_caches ({$label}): notoptions says unset, db has row");
        unset($notoptions['sfx_github_updater_token']);
        $cache['sfx_github_updater_token'] = t_envelope($A, 'old');
        check(T::revision() === 'old' && T::revision_fresh() === 'rev1', "fresh_read_ignores_primed_caches ({$label}): stale cache value");
        $db[t_key('sfx_github_updater_token')] = serialize(t_envelope($B, 'rev2'));
        check(T::revision_fresh() === 'rev2', "fresh read follows replace ({$label})");
        unset($db[t_key('sfx_github_updater_token')]);
        check(T::revision_fresh() === 'none' && T::revision() === 'old', "fresh read follows delete ({$label})");
        $db[t_key('sfx_github_updater_token')] = serialize(t_envelope($A, 'rev3'));
        check(T::revision_fresh() === 'rev3', "fresh read follows delete+recreate ({$label})");
    }

    // encryption (AC-12, AC-13)
    foreach ([false, true] as $multi) {
        $label = $multi ? 'multisite' : 'single';
        reset_state($multi);
        update_site_option(T::OPTION, t_envelope($A, 'rev1'));
        check(T::get() === $A && T::revision() === 'rev1' && T::state() === 'readable' && T::revision_fresh() === 'rev1', "round trip: an envelope in the spec format opens ({$label})");
        check(T::state() === 'readable', "state readable ({$label})");
        $t_salt = 'changed-salt';
        check(T::get() === '' && T::revision() === 'none' && T::state() === 'unreadable' && T::revision_fresh() === 'none', "wrong salt: no token, unreadable ({$label})");
        $t_salt = 'test-auth-salt';
        reset_state($multi);
        check(T::state() === 'absent', "state absent ({$label})");

        $good = t_envelope($A, 'r');
        $flip = base64_decode($good['cipher']);
        $flip[5] = chr(ord($flip[5]) ^ 1);
        $damaged = [
            'missing key' => array_diff_key($good, ['kid' => 1]),
            'extra key' => $good + ['x' => 1],
            'wrong kid' => ['kid' => str_repeat('0', 16)] + $good,
            'v as string' => ['v' => '1'] + $good,
            'non-canonical nonce' => ['nonce' => $good['nonce'] . "\n"] + $good,
            'short nonce' => ['nonce' => base64_encode(random_bytes(23))] + $good,
            'cipher too short' => ['cipher' => base64_encode(random_bytes(16))] + $good,
            'cipher too long' => ['cipher' => base64_encode(random_bytes(272))] + $good,
            'flipped byte' => ['cipher' => base64_encode($flip)] + $good,
            'empty revision' => ['revision' => ''] + $good,
            'nonce not a string' => ['nonce' => 5] + $good,
        ];
        foreach ($damaged as $kind => $raw) {
            reset_state($multi);
            update_site_option(T::OPTION, $raw);
            set_error_handler(static function (int $no, string $msg) use ($kind, $label): bool { check(false, "no warning for {$kind} ({$label}): {$msg}"); return true; });
            $ok = T::get() === '' && T::revision() === 'none' && T::state() === 'unreadable' && T::revision_fresh() === 'none';
            restore_error_handler();
            check($ok, "damaged envelope ({$kind}, {$label}): unreadable, no token");
        }

        foreach (['false' => false, 'null' => null, 'empty string' => ''] as $kind => $raw) {
            reset_state($multi);
            update_site_option(T::OPTION, $raw);
            check(T::state() === 'unreadable' && T::get() === '', "stored {$kind} ({$label}): unreadable, not absent");
        }

        // v0.44.0 plain record: bytes kept until a confirmed save or delete, never read
        reset_state($multi);
        update_site_option(T::OPTION, ['token' => $A, 'revision' => 'legacy']);
        check(T::get() === '' && T::state() === 'unreadable' && strpos($db[t_key(T::OPTION)], $A) !== false, "legacy plain record ({$label}): unreadable, bytes retained before recovery");
        check(save($B) === 'saved' && strpos($db[t_key(T::OPTION)], $A) === false && T::get() === $B, "legacy plain record ({$label}): a save replaces the bytes");
        reset_state($multi);
        update_site_option(T::OPTION, ['token' => $A, 'revision' => 'legacy']);
        check(del() === 'deleted' && !isset($db[t_key(T::OPTION)]), "legacy plain record ({$label}): a delete removes the row");

        // a delete whose unreadable row survives is a failure, for every kind of record
        foreach (['legacy' => ['token' => $A, 'revision' => 'legacy'], 'wrong key' => t_envelope($A, 'r', 'other-salt'), 'damaged' => $damaged['flipped byte'], 'readable' => t_envelope($A, 'r'), 'empty value' => null] as $kind => $raw) {
            reset_state($multi);
            if ($raw === null) {
                $db[t_key(T::OPTION)] = '';
            } else {
                update_site_option(T::OPTION, $raw);
            }
            S::record('auth', 401, 'x');
            $t_fail_write = true;
            check(del() === 'failed' && isset($db[t_key(T::OPTION)]) && S::last_failure() !== null && $t_transient_deleted === 0, "failed delete of a {$kind} record ({$label}): failed, nothing cleared");
            $t_fail_write = false;
            $t_fail_read = true;
            check(del() === 'failed' && S::last_failure() !== null && $t_transient_deleted === 0, "delete with a failed read-back, {$kind} record ({$label}): failed");
            $t_fail_read = false;
        }

        // sealing fails: nothing written, never plain (AC-13)
        reset_state($multi);
        $t_seal_throw = true;
        check(save($A) === 'encrypt_failed' && $db === [], "sealing throws ({$label}): encrypt_failed, nothing written");
        update_site_option(T::OPTION, t_envelope($B, 'keep'));
        check(save($A) === 'encrypt_failed' && T::get() === $B && T::revision() === 'keep', "sealing throws over a saved token ({$label}): old token stays");
        $t_seal_throw = false;
    }

    // salts_in_config, each case in its own process because constants cannot be redefined
    $cls = escapeshellarg(dirname(__DIR__) . '/inc/UpdaterToken.php');
    foreach ([['', 'false', 'no constants'], ["define('AUTH_KEY','k1');", 'false', 'AUTH_SALT missing'],
              ["define('AUTH_KEY','k1');define('AUTH_SALT','put your unique phrase here');", 'false', 'placeholder salt'],
              ["define('AUTH_KEY','k1');define('AUTH_SALT','Gib hier deine Zeichenkette ein');", 'false', 'translated placeholder salt'],
              ["define('AUTH_KEY','');define('AUTH_SALT','s1');", 'false', 'empty key'],
              ["define('AUTH_KEY','0');define('AUTH_SALT','s1');", 'false', 'key "0"'],
              ["define('AUTH_KEY','same');define('AUTH_SALT','same');", 'false', 'key equals salt'],
              ["define('AUTH_KEY','k1');define('AUTH_SALT','s1');define('NONCE_KEY','k1');", 'false', 'key duplicated by another constant'],
              ["define('AUTH_KEY','k1');define('SECRET_SALT','s9');", 'true', 'salt from SECRET_SALT'],
              ["define('AUTH_KEY','same');define('AUTH_SALT','same');define('SECRET_KEY','k2');define('SECRET_SALT','s2');", 'true', 'duplicates fall back to SECRET_*'],
              ["define('AUTH_KEY','k1');define('AUTH_SALT','s1');", 'true', 'both set']] as [$defs, $want, $kind]) {
        $stub = 'function __($t, $d = "default") { return $t === "put your unique phrase here" ? "Gib hier deine Zeichenkette ein" : $t; }';
        $code = $stub . $defs . "require {$cls}; echo var_export(SFX\\UpdaterToken::salts_in_config(), true);";
        check(trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code))) === $want, "salts_in_config: {$kind} -> {$want}");
    }

    echo $failures === 0 ? "All passed\n" : "{$failures} failed\n";
    exit($failures === 0 ? 0 : 1);
}
