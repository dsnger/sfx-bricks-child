<?php

declare(strict_types=1);

namespace SFX\SecurityHeader;

use SFX\HtaccessBlock;

/**
 * The delivery status on the Security Header page (spec "The check"): what
 * the server block and the last check found, read from the stored state and
 * the file. Sends no request on page load; "Check now" does that.
 */
final class StatusPanel
{

    /** Why the switch cannot be used here, or '' when it can. */
    public static function switch_unavailable(): string
    {
        if (is_multisite()) {
            return __('Not available on multisite: the theme never writes server files there. Add the lines below by hand.', 'sfxtheme');
        }
        $server = ServerSync::server();
        if ($server === 'nginx') {
            return __('Your server runs nginx, which does not read the .htaccess. Add the lines below to the nginx configuration.', 'sfxtheme');
        }
        if ($server === 'unknown') {
            return __('The web server could not be recognised. Add the lines below to its configuration.', 'sfxtheme');
        }

        return '';
    }

    /** Plain text for a stored reason code. */
    public static function reason(string $code): string
    {
        $texts = [
            'busy'               => __('the .htaccess was being changed at that moment; it is retried automatically', 'sfxtheme'),
            'intent_unreadable'  => __('the settings could not be read from the database; it is retried automatically', 'sfxtheme'),
            'multisite'          => __('multisite: the theme does not write server files; delete the lines from "# BEGIN SFX Security Headers" to "# END SFX Security Headers" by hand', 'sfxtheme'),
            'markers_damaged'    => __('the theme\'s marker lines in the .htaccess are damaged', 'sfxtheme'),
            'server'             => __('this server does not read the .htaccess', 'sfxtheme'),
            'values'             => __('a setting holds a value that cannot be written as server configuration', 'sfxtheme'),
            'not_writable'       => __('the .htaccess is not writable', 'sfxtheme'),
            'cannot_check'       => __('the site could not be checked safely, so nothing was written', 'sfxtheme'),
            'restore_failed'     => __('writing the .htaccess failed and writing its previous content back failed too: restore the .htaccess from a backup now', 'sfxtheme'),
            'short_write'        => __('writing the .htaccess failed; its previous content was written back', 'sfxtheme'),
            'site_failed'        => __('the site stopped answering after the change, so it was undone', 'sfxtheme'),
            'check_failed'       => __('the theme\'s check of the site failed after the change, so it was undone', 'sfxtheme'),
            'rollback_failed'    => __('the check after the change failed and undoing it failed', 'sfxtheme'),
            'not_checked'        => __('not checked — run Check now', 'sfxtheme'),
            'paused'             => __('paused — the server does not accept the lines: after the last change the site stopped answering, so it was undone. The theme tries again only when you press Try again or change a setting', 'sfxtheme'),
            'paused_check_failed' => __('paused — after the last change the theme\'s check of the site failed (see the last reconcile), so it was undone. The theme tries again only when you press Try again or change a setting', 'sfxtheme'),
            'paused_rollback_failed' => __('paused — after the last change the check of the site failed, and undoing it failed: check the .htaccess now. The theme tries again only when you press Try again or change a setting', 'sfxtheme'),
            'paused_interrupted' => __('paused — a change of the .htaccess was interrupted before its outcome was stored. Run Check now; the theme tries again only when you press Try again or change a setting', 'sfxtheme'),
            'not_readable'       => __('the .htaccess cannot be read', 'sfxtheme'),
            'state_unwritable'   => __('the theme could not store its state in the database, so nothing was written; it is retried automatically', 'sfxtheme'),
            'pending_removal'    => __('the theme\'s lines are still in the .htaccess although they are switched off', 'sfxtheme'),
            'missing'            => __('the theme\'s lines are not in the .htaccess yet', 'sfxtheme'),
            'origin'             => __('the answers did not come from this site\'s PHP (a CDN or proxy answered)', 'sfxtheme'),
            'off_site_redirect'  => __('the home page redirects to another address', 'sfxtheme'),
            'too_many_redirects' => __('the home page redirects too often', 'sfxtheme'),
            'timeout'            => __('the request timed out', 'sfxtheme'),
            'network'            => __('the request failed', 'sfxtheme'),
            'cache_not_observed' => __('cache not observed: the page answer showed no sign of a page cache', 'sfxtheme'),
            'no_comparison'      => __('the comparison request gave no usable answer', 'sfxtheme'),
            'soft_404'           => __('every address answers with a page, so the answer proves nothing', 'sfxtheme'),
            'error'              => __('the request failed', 'sfxtheme'),
            'redirect'           => __('the answer was a redirect', 'sfxtheme'),
            'status'             => __('the answer was not successful', 'sfxtheme'),
            'challenge'          => __('a bot challenge answered', 'sfxtheme'),
            'empty'              => __('the answer was empty', 'sfxtheme'),
            'repeated'           => __('the uncached answer sends it twice, so there is nothing to compare', 'sfxtheme'),
            'settings_changed'   => __('the settings changed twice while the theme was checking the site; it is retried automatically', 'sfxtheme'),
            'not_css'            => __('style.css did not answer with a stylesheet', 'sfxtheme'),
            'cut'                => __('the value was too long to compare', 'sfxtheme'),
        ];

        return $texts[$code] ?? $code;
    }

    public static function render(): void
    {
        $path = ServerSync::path();
        $server = ServerSync::server();
        $read = HtaccessBlock::read($path, ServerSync::MARKER);
        $state = ServerSync::state();
        $last = (array) ($state['last'] ?? []);
        $check = isset($state['check']) ? (array) $state['check'] : null;
        $switch = !empty(get_option(ServerSync::SWITCH, false));
        $unavailable = self::switch_unavailable();
        $writable = $read['exists'] ? is_writable($path) : is_writable(dirname($path));
        $servers = ['apache' => 'Apache', 'litespeed' => 'LiteSpeed', 'nginx' => 'nginx', 'unknown' => __('unknown', 'sfxtheme')];
        ?>
        <div class="sfx-card sfx-header-delivery">
            <h2 class="sfx-section-title"><?php esc_html_e('Delivery to cached pages and files', 'sfxtheme'); ?></h2>
            <table class="sfx-form-table">
                <tr><th scope="row"><?php esc_html_e('Server', 'sfxtheme'); ?></th><td><?php echo esc_html($servers[$server]); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('.htaccess', 'sfxtheme'); ?></th><td><code><?php echo esc_html($path); ?></code> — <?php echo esc_html($writable ? __('writable', 'sfxtheme') : __('not writable', 'sfxtheme')); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Switch', 'sfxtheme'); ?></th><td><?php echo esc_html($switch ? __('on', 'sfxtheme') : __('off', 'sfxtheme')); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Theme\'s lines', 'sfxtheme'); ?></th><td><?php self::render_block_state($read, $last, $path, $unavailable); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Last sync', 'sfxtheme'); ?></th><td><?php self::render_last($last); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('Page cache found', 'sfxtheme'); ?></th><td><?php $cache = \SFX\PageCache::detect(); echo esc_html($cache['name'] !== '' ? $cache['name'] : __('none recognised', 'sfxtheme')); ?></td></tr>
            </table>
            <?php
            self::render_other_lines($read['bytes']);
            self::render_check($check, $switch, $server);
            ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(Controller::CHECK_ACTION); ?>">
                <?php wp_nonce_field(Controller::CHECK_ACTION); ?>
                <?php submit_button(__('Check now', 'sfxtheme'), 'secondary', 'submit', false); ?>
            </form>
            <?php
            if (ServerSync::paused()) {
                self::retry_button();
            }
            $failed = in_array($last['result'] ?? '', ['refused', 'failed', 'rolled_back'], true) && $unavailable === '';
            if ($unavailable !== '' || $failed) {
                self::render_snippet($server, $unavailable !== '');
            }
            ?>
        </div>
        <?php
    }

    /** Try again after a rollback (AC-15): admin-post action, checked like Check now. */
    public static function retry_button(): void
    {
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(Controller::RETRY_ACTION); ?>">
            <?php wp_nonce_field(Controller::RETRY_ACTION); ?>
            <?php submit_button(__('Try again', 'sfxtheme'), 'secondary', 'submit', false); ?>
        </form>
        <?php
    }

    private static function render_block_state(array $read, array $last, string $path, string $unavailable): void
    {
        if ($read['markers'] === 'damaged') {
            echo '<span class="sfx-status-red">' . esc_html(sprintf(
                /* translators: %s: line numbers */
                __('Marker lines damaged (lines %s): nothing is written. Keep exactly one "# BEGIN SFX Security Headers" line followed by one "# END SFX Security Headers" line, or delete both with the lines between them.', 'sfxtheme'),
                implode(', ', $read['damaged_lines'])
            )) . '</span>';

            return;
        }
        if (($last['result'] ?? '') === 'write_started') {
            echo '<span class="sfx-status-red">' . esc_html(sprintf(
                /* translators: %s: path of the .htaccess */
                __('Not checked — run Check now. If the site misbehaves, delete the lines from "# BEGIN SFX Security Headers" to "# END SFX Security Headers" in %s.', 'sfxtheme'),
                $path
            )) . '</span>';

            return;
        }
        $why = ServerSync::outdated();
        if ($why !== null) {
            echo '<span class="sfx-status-red">' . esc_html(sprintf(
                /* translators: %s: reason */
                __('Outdated: %s', 'sfxtheme'),
                self::reason($why)
            )) . '</span>';
            if ($why === 'values') {
                $refused = ServerRules::apache(HeaderSet::visitor())['refused'];
                echo ' ' . esc_html(sprintf(
                    /* translators: %s: setting names */
                    __('Fix these settings: %s', 'sfxtheme'),
                    implode(', ', array_unique($refused))
                ));
            }

            return;
        }
        if ($read['block'] !== null) {
            echo '<span class="sfx-status-green">' . esc_html__('Current', 'sfxtheme') . '</span>';
        } elseif ($unavailable !== '') {
            echo esc_html($unavailable);
        } else {
            esc_html_e('None (switch off)', 'sfxtheme');
        }
    }

    private static function render_last(array $last): void
    {
        if ($last === []) {
            esc_html_e('Not yet', 'sfxtheme');

            return;
        }
        $results = [
            'written'       => __('written and checked', 'sfxtheme'),
            'current'       => __('current, nothing to change', 'sfxtheme'),
            'removed'       => __('removed', 'sfxtheme'),
            'refused'       => __('not written', 'sfxtheme'),
            'failed'        => __('failed', 'sfxtheme'),
            'rolled_back'   => __('undone', 'sfxtheme'),
            'write_started' => __('written, not checked', 'sfxtheme'),
        ];
        $text = wp_date('Y-m-d H:i', (int) ($last['time'] ?? 0)) . ' — ' . ($results[$last['result'] ?? ''] ?? (string) ($last['result'] ?? ''));
        if (($last['reason'] ?? '') !== '') {
            $text .= ': ' . self::reason((string) $last['reason']);
        }
        if (($last['seen'] ?? '') !== '') {
            $text .= ' (' . sprintf(__('seen: %s', 'sfxtheme'), (string) $last['seen']) . ')';
        }
        if (($last['seen_after_rollback'] ?? '') !== '') {
            $text .= ' (' . sprintf(__('after undoing: %s', 'sfxtheme'), (string) $last['seen_after_rollback']) . ')';
        }
        echo esc_html($text);
        $busy = ServerSync::busy();
        if ($busy !== null) {
            echo '<br>' . esc_html(sprintf(
                /* translators: %s: date and time */
                __('Then, %s: the .htaccess was being changed at that moment; it is retried automatically', 'sfxtheme'),
                wp_date('Y-m-d H:i', (int) ($busy['time'] ?? 0))
            ));
        }
        if (($last['reason'] ?? '') === 'rollback_failed') {
            echo '<br><span class="sfx-status-red">' . esc_html(sprintf(
                /* translators: %s: path of the .htaccess */
                __('Delete the lines from "# BEGIN SFX Security Headers" to "# END SFX Security Headers" in %s by hand.', 'sfxtheme'),
                ServerSync::path()
            )) . '</span>';
        }
        if (!empty($last['server_may_not_apply'])) {
            $red = array_filter((array) ($last['file'] ?? []), static fn($cell): bool => \SFX\HeaderDelivery::red((array) $cell)) !== [];
            echo '<br>' . ($red ? '<span class="sfx-status-red">' : '<span>') . esc_html__('None of the headers arrived on style.css: the server may not apply the lines (mod_headers missing, or LiteSpeed).', 'sfxtheme') . '</span>';
        } else {
            // A partial result of the after-write check is shown too, not only "none arrived".
            $labels = self::result_labels();
            $bad = [];
            $red = false;
            foreach ((array) ($last['file'] ?? []) as $name => $cell) {
                $result = (string) ($cell['result'] ?? '');
                if ($result !== '' && $result !== 'ok') {
                    $bad[] = ($labels[$result] ?? $result) . ': ' . $name;
                    $red = $red || \SFX\HeaderDelivery::red((array) $cell);
                }
            }
            if ($bad !== []) {
                echo '<br><span class="' . ($red ? 'sfx-status-red' : '') . '">' . esc_html(sprintf(
                    /* translators: %s: list of headers with their result */
                    __('After the write, on style.css: %s', 'sfxtheme'),
                    implode('; ', $bad)
                )) . '</span>';
                if (!$red) {
                    echo '<br>' . esc_html(self::not_judged());
                }
            }
        }
        if (in_array($last['result'] ?? '', ['written', 'removed'], true)) {
            echo '<br>' . esc_html__('Purge your page cache and CDN so stored pages pick up the new headers.', 'sfxtheme');
        }
    }

    private static function render_other_lines(string $bytes): void
    {
        $other = ServerRules::other_header_lines($bytes, ServerSync::MARKER);
        if ($other === []) {
            return;
        }
        echo '<p>' . esc_html__('Your .htaccess also sets these headers outside the theme\'s block. They may add to or replace the theme\'s values on pages from the page cache and on files; the check below shows what arrives.', 'sfxtheme') . '</p><ul>';
        foreach ($other as $o) {
            echo '<li>' . esc_html(sprintf(
                /* translators: 1: line number, 2: header name or "not recognised" */
                __('Line %1$d: %2$s', 'sfxtheme'),
                $o['line'],
                $o['recognised'] ? $o['name'] : __('not recognised', 'sfxtheme')
            )) . '</li>';
        }
        echo '</ul>';
    }

    private static function render_check(?array $check, bool $switch, string $server): void
    {
        if ($check === null) {
            echo '<p>' . esc_html__('Not checked yet. Check now measures what arrives on a cached page and on a file.', 'sfxtheme') . '</p>';

            return;
        }
        echo '<p>' . esc_html(sprintf(
            /* translators: 1: date, 2: URL */
            __('Last check: %1$s, %2$s', 'sfxtheme'),
            wp_date('Y-m-d H:i', (int) ($check['time'] ?? 0)),
            (string) ($check['url'] ?? '—')
        )) . '</p>';
        if (($check['result'] ?? '') !== 'checked') {
            echo '<p>' . esc_html(sprintf(
                /* translators: %s: reason */
                __('Not checked: %s', 'sfxtheme'),
                self::reason((string) ($check['reason'] ?? ''))
            )) . '</p>';

            return;
        }
        $labels = self::result_labels();
        $expected = ServerSync::expected();
        $red_page = false;
        $file_red = false;
        $missing = false;
        $hint = false;
        $shown = [];
        foreach ((array) ($check['rows'] ?? []) as $name => $row) {
            $page = (array) ($row['page'] ?? []);
            $file = (array) ($row['file'] ?? []);
            if (isset($expected[$name]) || ($page['result'] ?? 'ok') !== 'ok' || ($file['result'] ?? 'ok') !== 'ok') {
                $shown[$name] = ['page' => $page, 'file' => $file];
            }
        }
        // A reason every unmeasured cell of a column shares is said once above the table (D28).
        $shared = [];
        foreach (['page' => __('Cached page', 'sfxtheme'), 'file' => 'style.css'] as $col => $label) {
            $reasons = array_unique(array_map(static fn(array $r): string => (string) ($r[$col]['reason'] ?? ''), array_filter($shown, static fn(array $r): bool => ($r[$col]['result'] ?? '') === 'not_checked')));
            if (count($reasons) === 1) {
                $shared[$col] = true;
                echo '<p>' . esc_html(sprintf(
                    /* translators: 1: column (Cached page or style.css), 2: reason */
                    __('%1$s: not checked — %2$s', 'sfxtheme'),
                    $label,
                    self::reason((string) reset($reasons))
                )) . '</p>';
            }
        }
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Header', 'sfxtheme') . '</th><th>' . esc_html__('Cached page', 'sfxtheme') . '</th><th>style.css</th></tr></thead><tbody>';
        foreach ((array) ($check['rows'] ?? []) as $name => $row) {
            $page = (array) ($row['page'] ?? []);
            $file = (array) ($row['file'] ?? []);
            if (!isset($expected[$name]) && ($page['result'] ?? 'ok') === 'ok' && ($file['result'] ?? 'ok') === 'ok') {
                continue; // switched off and absent: nothing to show
            }
            $red_page = $red_page || \SFX\HeaderDelivery::red($page);
            $file_red = $file_red || \SFX\HeaderDelivery::red($file);
            $missing = $missing || (($page['result'] ?? '') === 'missing' && \SFX\HeaderDelivery::red($page)) || (($file['result'] ?? '') === 'missing' && \SFX\HeaderDelivery::red($file));
            $hint = $hint || (!in_array($page['result'] ?? 'ok', ['ok', 'not_checked'], true) && !\SFX\HeaderDelivery::red($page))
                || (!in_array($file['result'] ?? 'ok', ['ok', 'not_checked'], true) && !\SFX\HeaderDelivery::red($file));
            echo '<tr><td>' . esc_html((string) $name) . '</td>';
            foreach (['page' => $page, 'file' => $file] as $col => $cell) {
                $result = (string) ($cell['result'] ?? '');
                $red = \SFX\HeaderDelivery::red($cell);
                $neutral = !$red && !in_array($result, ['ok', 'not_checked'], true);
                if ($result === 'not_checked') {
                    $text = isset($shared[$col]) ? $labels['not_checked'] : sprintf(__('not checked: %s', 'sfxtheme'), self::reason((string) ($cell['reason'] ?? '')));
                } else {
                    $text = ($labels[$result] ?? $result) . ($neutral ? ' ' . __('(neutral)', 'sfxtheme') : '');
                }
                $class = $red ? 'sfx-status-red' : ($result === 'ok' ? 'sfx-status-green' : ($neutral ? 'sfx-status-muted' : ''));
                echo '<td class="' . esc_attr($class) . '">' . esc_html($text) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
        if ($hint) {
            echo '<p>' . esc_html(self::not_judged()) . '</p>';
        }
        if (!$red_page && !$file_red) {
            return; // nothing measured red; an unmeasured cell shows its own reason
        }
        if (!$red_page) {
            // Only the file is short: the cache is not the cause.
            echo '<p class="sfx-status-red">' . esc_html(!$switch
                ? __('Switch on "Also deliver headers through the .htaccess": it covers all files.', 'sfxtheme')
                : __('The theme\'s lines do not take effect on files here: check that mod_headers is active (on LiteSpeed ask your host) and that no other rule removes them.', 'sfxtheme')) . '</p>';
            if ($missing && $server === 'litespeed') {
                echo '<p>' . esc_html__('LiteSpeed: not promised for this feature — ask your host.', 'sfxtheme') . '</p>';
            }

            return;
        }
        $cause = __('The page cache answers from PHP before the theme (e.g. WP Fastest Cache "via php", often behind a proxy where its rewrite rules do not match), or a proxy/CDN keeps older answers. The theme cannot add headers there. Remedy: make the cache\'s rewrite rules work (for WP Fastest Cache behind a proxy, Apache must see the request as HTTPS), purge proxy/CDN caches, or set the headers in the server or proxy configuration.', 'sfxtheme');
        if (!$switch) {
            $cause = __('Switch on "Also deliver headers through the .htaccess": it covers pages the cache serves as files and all files.', 'sfxtheme') . ' ' . $cause;
        } elseif ($file_red) {
            $cause = __('Possible causes: the theme\'s lines do not take effect on this server, or the page cache answers from PHP before the theme, or a proxy/CDN keeps older answers. Possible remedies: check that mod_headers is active, make the cache\'s rewrite rules work, purge proxy/CDN caches, or set the headers in the server or proxy configuration.', 'sfxtheme');
        }
        echo '<p class="sfx-status-red">' . esc_html($cause) . '</p>';
        if ($missing && $server === 'litespeed') {
            echo '<p>' . esc_html__('LiteSpeed: not promised for this feature — ask your host.', 'sfxtheme') . '</p>';
        }
    }

    /** Why a deviation that is not red is still shown (story's fifth change record). */
    private static function not_judged(): string
    {
        return __('Not red: the risk grading covers only the six protective headers (HSTS, CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy), and X-Frame-Options counts as covered when a Content-Security-Policy with frame-ancestors \'none\' or \'self\' arrives; the others and headers sent in addition are compared for delivery, not judged.', 'sfxtheme');
    }

    /** @return array<string, string> delivery result => label */
    private static function result_labels(): array
    {
        return [
            'ok'          => __('arrives', 'sfxtheme'),
            'missing'     => __('missing', 'sfxtheme'),
            'differs'     => __('differs (outdated, or another rule changes it)', 'sfxtheme'),
            'still_sent'  => __('still sent although switched off', 'sfxtheme'),
            'conflict'    => __('conflict (sent twice)', 'sfxtheme'),
            'not_checked' => __('not checked', 'sfxtheme'),
        ];
    }

    private static function render_snippet(string $server, bool $unavailable): void
    {
        $headers = HeaderSet::visitor();
        if ($server !== 'nginx') {
            $apache = ServerRules::apache($headers);
            $lines = array_merge(['# BEGIN ' . ServerSync::MARKER], $apache['lines'], ['# END ' . ServerSync::MARKER]);
            echo '<p>' . esc_html__('Apache: add these lines at the top of the .htaccess by hand.', 'sfxtheme') . '</p>';
            echo '<pre class="sfx-snippet"><code>' . esc_html(implode("\n", $lines)) . '</code></pre>';
            if ($apache['refused'] !== []) {
                echo '<p>' . esc_html(sprintf(__('Left out, fix these settings first: %s', 'sfxtheme'), implode(', ', array_unique($apache['refused'])))) . '</p>';
            }
        }
        if (!$unavailable || !(in_array($server, ['nginx', 'unknown'], true) || is_multisite())) {
            return;
        }
        $nginx = ServerRules::nginx($headers);
        echo '<p>' . esc_html__('nginx: add these lines to the location blocks that serve files (images, CSS, JS) and, if your page cache serves HTML files directly through nginx, to that location. Not to the PHP location: PHP already sends these headers there. nginx does not inherit add_header into a location that has its own add_header lines; repeat them there. If such a location already has an add_header line for one of these names, replace it instead of adding a second one.', 'sfxtheme') . '</p>';
        echo '<pre class="sfx-snippet"><code>' . esc_html(implode("\n", $nginx['lines'])) . '</code></pre>';
        if ($nginx['left_out'] !== []) {
            echo '<p>' . esc_html(sprintf(__('Left out because nginx cannot take the value literally: %s', 'sfxtheme'), implode(', ', array_unique($nginx['left_out'])))) . '</p>';
        }
    }
}
