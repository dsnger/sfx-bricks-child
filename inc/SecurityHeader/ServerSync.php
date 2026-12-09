<?php

declare(strict_types=1);

namespace SFX\SecurityHeader;

use SFX\HeaderDelivery;
use SFX\HtaccessBlock;

/**
 * Keeps the theme's block in the root .htaccess in step with the settings
 * (reconcile), writes it only after the site proved it answers and checks it
 * afterwards (AC-4), removes it when it is no longer wanted, and measures
 * what arrives (AC-9). Every file change goes through HtaccessBlock.
 */
final class ServerSync
{
    public const MARKER = 'SFX Security Headers';
    public const STATE = 'sfx_security_header_server_state';
    /** "Busy" (the lock was held), written outside the lock: its own option, so it never rewrites the state and its pause. */
    public const BUSY = 'sfx_security_header_busy';
    public const SWITCH = 'sfx_security_header_htaccess';

    public static function path(): string
    {
        return HtaccessBlock::path();
    }

    /** apache|litespeed|nginx|unknown */
    public static function server(): string
    {
        global $is_apache, $is_nginx;
        if (!empty($is_apache)) {
            return stripos((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''), 'litespeed') !== false ? 'litespeed' : 'apache';
        }

        return !empty($is_nginx) ? 'nginx' : 'unknown';
    }

    public static function state(): array
    {
        return (array) get_option(self::STATE, []);
    }

    /**
     * A trigger that found the lock held after the last record, or null (orchestrator, msg_a537bdc8f78f).
     * It sits beside the last record and never replaces it: a later record makes it stale.
     */
    public static function busy(): ?array
    {
        $busy = get_option(self::BUSY, null);
        $last = (array) (self::state()['last'] ?? []);

        return is_array($busy) && ($busy['after'] ?? null) === ($last['time'] ?? null) ? $busy : null;
    }

    private static function note_busy(string $trigger): void
    {
        try {
            $after = ((array) (self::stored()['last'] ?? []))['time'] ?? null;
        } catch (\RuntimeException $e) {
            return;
        }
        update_option(self::BUSY, ['time' => time(), 'trigger' => $trigger, 'after' => $after], false);
    }

    /** What a failed check after a change saw: a server error, or a check that failed without one. */
    private static function failure(array $probe): string
    {
        return (int) ($probe['page']['status'] ?? 0) >= 500 || (int) ($probe['file']['status'] ?? 0) >= 500 ? 'site_failed' : 'check_failed';
    }

    /** The headers the block should carry, lower-case names, empty values dropped. */
    public static function expected(): array
    {
        $expected = [];
        foreach (HeaderSet::visitor() as $name => $value) {
            if ((string) $value !== '') {
                $expected[strtolower($name)] = (string) $value;
            }
        }

        return $expected;
    }

    /** Module enabled and switch on, read from the options rows. @throws \RuntimeException */
    public static function intent(): bool
    {
        $general = HtaccessBlock::fresh_option('sfx_general_options');
        $switch = HtaccessBlock::fresh_option(self::SWITCH);

        return is_array($general) && !empty($general['enable_security_header']) && !empty($switch);
    }

    public static function reconcile(string $trigger): array
    {
        $r = HtaccessBlock::locked(static fn () => self::reconcile_locked($trigger));
        if (is_array($r) && ($r['reason'] ?? '') === 'busy' && !isset($r['result'])) {
            self::note_busy($trigger);
        }

        return self::state();
    }

    /** Removal whatever the intent (theme switched away); never on multisite. */
    public static function remove(string $trigger): array
    {
        if (is_multisite()) {
            return self::state();
        }
        $r = HtaccessBlock::locked(static function () use ($trigger): array {
            $path = self::path();
            $read = HtaccessBlock::read($path, self::MARKER);

            return $read['markers'] === 'valid' ? self::remove_locked($path, $trigger) : self::state();
        });
        if (($r['reason'] ?? '') === 'busy' && !isset($r['last'])) {
            self::note_busy($trigger);
        }

        return self::state();
    }

    /** Check now: reconcile and measure under one lock hold. */
    public static function reconcile_and_check(): array
    {
        $r = HtaccessBlock::locked(static function (): array {
            self::reconcile_locked('check_now');
            $check = self::check_locked();
            $state = self::state();
            // A write that was published but never checked: a successful check of that block completes it.
            $last = (array) ($state['last'] ?? []);
            $measured = ($check['result'] ?? '') === 'checked';
            foreach ((array) ($check['rows'] ?? []) as $row) {
                // style.css must be measured; the page may be "no cache seen" on a site without a page cache.
                $page_open = ($row['page']['result'] ?? '') === 'not_checked' && ($row['page']['reason'] ?? '') !== 'cache_not_observed';
                $measured = $measured && !$page_open && ($row['file']['result'] ?? '') !== 'not_checked';
            }
            if (($last['result'] ?? '') === 'write_started' && $measured) {
                $block = HtaccessBlock::read(self::path(), self::MARKER)['block'];
                if ($block !== null && ServerRules::hash($block) === ($last['hash'] ?? '')) {
                    if ((string) (((array) ($state['paused'] ?? []))['reason'] ?? '') === 'interrupted') {
                        self::set('paused', null);
                    }
                    $state = self::record(['result' => 'written', 'reason' => '', 'hash' => $last['hash'], 'url' => (string) ($last['url'] ?? ''), 'trigger' => 'check_now']);
                }
            }

            return $state;
        });
        if (($r['reason'] ?? '') === 'busy' && !isset($r['rows'])) {
            self::note_busy('check_now');
        }

        return self::state();
    }

    /**
     * A write made the site fail (D23, AC-15): no automatic attempt until Try again or a settings
     * change. Its own state entry, so records of later runs (busy, measurements) never end it.
     */
    public static function paused(): bool
    {
        try {
            return !empty(((array) HtaccessBlock::fresh_option(self::STATE))['paused']);
        } catch (\RuntimeException $e) {
            return true; // cannot tell: no automatic attempt
        }
    }

    /** Why the server headers are outdated, or null when they match the intent. */
    public static function outdated(): ?string
    {
        $state = self::state();
        $last = (array) ($state['last'] ?? []);
        if (($last['result'] ?? '') === 'write_started') {
            return 'not_checked';
        }
        $why_last = self::busy() !== null ? 'busy' : (string) ($last['reason'] ?? '');
        $pause = (array) ($state['paused'] ?? []);
        if ($pause !== []) {
            $why = (string) ($pause['reason'] ?? '');

            return in_array($why, ['rollback_failed', 'check_failed', 'interrupted'], true) ? 'paused_' . $why : 'paused';
        }
        $block = HtaccessBlock::read(self::path(), self::MARKER);
        if ($block['markers'] === 'damaged') {
            return 'markers_damaged';
        }
        if ($block['markers'] === 'unreadable') {
            return 'not_readable';
        }
        $general = (array) get_option('sfx_general_options', []);
        $intent = !empty($general['enable_security_header']) && !empty(get_option(self::SWITCH, false));
        if (!$intent) {
            return $block['block'] !== null ? ($why_last ?: 'pending_removal') : null;
        }
        if (is_multisite()) {
            return $block['block'] !== null ? 'multisite' : null; // a block left from before must be removed by hand
        }
        if (!in_array(self::server(), ['apache', 'litespeed'], true)) {
            return null; // nothing to sync here: the page shows the snippet
        }
        $wanted = ServerRules::apache(HeaderSet::visitor());
        if ($wanted['refused'] !== []) {
            return 'values';
        }

        return $block['block'] === $wanted['lines'] ? null : ($why_last ?: 'missing');
    }

    /** Set while a reconcile restarts because the settings changed under it: one restart at most. */
    private static bool $restarted = false;

    /** Drops this request's cached copies of the settings, so another request's change is seen. */
    private static function forget_settings(): void
    {
        foreach (array_merge(Settings::OPTIONS, [self::SWITCH, 'sfx_general_options', 'alloptions', 'notoptions']) as $name) {
            wp_cache_delete($name, 'options');
        }
    }

    private static function reconcile_locked(string $trigger): array
    {
        self::forget_settings();
        $resumed = self::paused();
        if ($resumed) {
            if (in_array($trigger, ['admin', 'cron', 'check_now'], true)) {
                return self::state(); // the automatic triggers; Check now goes on to measure only
            }
            // Try again and saved settings keep the pause until an attempt succeeds (AC-15).
        }
        try {
            $intent = self::intent();
        } catch (\RuntimeException $e) {
            return self::record(['result' => 'failed', 'reason' => 'intent_unreadable', 'trigger' => $trigger]);
        }
        $path = self::path();
        $read = HtaccessBlock::read($path, self::MARKER);
        if (is_multisite()) {
            return self::record(['result' => 'refused', 'reason' => 'multisite', 'trigger' => $trigger]);
        }
        if ($read['markers'] === 'damaged') {
            return self::record(['result' => 'refused', 'reason' => 'markers_damaged', 'lines' => $read['damaged_lines'], 'trigger' => $trigger]);
        }
        if ($read['markers'] === 'unreadable') {
            return self::record(['result' => 'refused', 'reason' => 'not_readable', 'trigger' => $trigger]);
        }
        if (!$intent) {
            if ($read['block'] === null) {
                return $resumed ? self::set('paused', null) : self::state();
            }
            $r = self::remove_locked($path, $trigger);

            return $resumed && ($r['last']['result'] ?? '') === 'removed' ? self::set('paused', null) : $r;
        }
        if (!in_array(self::server(), ['apache', 'litespeed'], true)) {
            if (self::server() === 'unknown' && PHP_SAPI === 'cli' && empty($_SERVER['SERVER_SOFTWARE'])) {
                return self::state(); // WP-CLI cannot tell the server; the next admin request reconciles
            }

            return self::record(['result' => 'refused', 'reason' => 'server', 'trigger' => $trigger]);
        }
        $wanted = ServerRules::apache(HeaderSet::visitor());
        if ($wanted['refused'] !== []) {
            return self::record(['result' => 'refused', 'reason' => 'values', 'settings' => array_values(array_unique($wanted['refused'])), 'trigger' => $trigger]);
        }
        $hash = ServerRules::hash($wanted['lines']);
        if ($read['block'] === $wanted['lines'] && $resumed) {
            // The block that failed may still be in place (undo failed): equal bytes prove nothing.
            // Healthy now → current; still failing → our block comes out and the pause stays.
            $url = Origin::canonical_url()['url'] ?? ((string) (self::state()['url'] ?? '') ?: home_url('/'));
            $now = self::probe($url);
            if ($now['ok']) {
                self::record(['result' => 'current', 'reason' => '', 'hash' => $hash, 'url' => $url, 'trigger' => $trigger]);

                return self::set('paused', null);
            }
            // The old pause is still stored: if the removal's outcome cannot be stored, it stays.
            // The checked removal of D22: a removal that breaks a site answering before is put back.
            $out = HtaccessBlock::remove_checked($path, self::MARKER, [$url, get_stylesheet_uri()], !empty(self::state()['created_file']));
            $reason = $out['ok'] ? self::failure($now) : 'rollback_failed';
            $after = !$out['ok'] ? sprintf(
                /* translators: %s: reason */
                __('removing the block failed (%s)', 'sfxtheme'),
                StatusPanel::reason((string) $out['reason'])
            ) : (!empty($out['rolled_back']) ? __('removing the block broke the site, so it was put back', 'sfxtheme')
                : (!empty($out['checked']) ? __('the site answers without the block', 'sfxtheme') : __('not checked: the site did not answer before', 'sfxtheme')));
            self::set('paused', ['time' => time(), 'reason' => $reason]);

            return self::record(['result' => 'rolled_back', 'reason' => $reason, 'seen' => $now['seen'], 'seen_after_rollback' => $after, 'url' => $url, 'trigger' => $trigger]);
        }
        if ($read['block'] === $wanted['lines']) {
            $last = (array) (self::state()['last'] ?? []);
            if (in_array($last['result'] ?? '', ['written', 'write_started'], true) && ($last['hash'] ?? '') === $hash) {
                return self::state(); // keep what the write saw, or that it was never checked
            }

            return self::record(['result' => 'current', 'reason' => '', 'hash' => $hash, 'trigger' => $trigger]);
        }
        if (file_exists($path) ? !is_writable($path) : !is_writable(dirname($path))) {
            return self::record(['result' => 'refused', 'reason' => 'not_writable', 'trigger' => $trigger]);
        }

        return self::write_locked($path, $wanted['lines'], $read['block'], $trigger);
    }

    private static function write_locked(string $path, array $lines, ?array $previous, string $trigger): array
    {
        $canonical = Origin::canonical_url();
        if ($canonical['url'] === null) {
            return self::record(['result' => 'refused', 'reason' => 'cannot_check', 'seen' => $canonical['reason'], 'trigger' => $trigger]);
        }
        $url = $canonical['url'];
        $before = self::probe($url);
        if (!$before['ok']) {
            return self::record(['result' => 'refused', 'reason' => 'cannot_check', 'seen' => $before['seen'], 'url' => $url, 'trigger' => $trigger]);
        }
        // The settings may have changed during the requests above: publish only what is wanted now.
        self::forget_settings();
        try {
            $still = self::intent();
        } catch (\RuntimeException $e) {
            return self::record(['result' => 'failed', 'reason' => 'intent_unreadable', 'trigger' => $trigger]);
        }
        $now = $still ? ServerRules::apache(HeaderSet::visitor()) : null;
        if ($now === null || $now['refused'] !== [] || $now['lines'] !== $lines) {
            if (self::$restarted) {
                return self::record(['result' => 'failed', 'reason' => 'settings_changed', 'trigger' => $trigger]);
            }
            self::$restarted = true;
            try {
                return self::reconcile_locked($trigger);
            } finally {
                self::$restarted = false;
            }
        }
        $hash = ServerRules::hash($lines);
        $held = self::state()['paused'] ?? null; // a pause from before this attempt
        if (!self::arm()) {
            return self::record(['result' => 'failed', 'reason' => 'state_unwritable', 'url' => $url, 'trigger' => $trigger]);
        }
        self::record(['result' => 'write_started', 'reason' => '', 'hash' => $hash, 'url' => $url, 'trigger' => $trigger]);
        $w = HtaccessBlock::put($path, self::MARKER, $lines);
        if (!$w['ok']) {
            // Unchanged or written back: the pause from before (if any) stands. A failed write-back keeps the site in doubt.
            self::set('paused', $w['reason'] === 'restore_failed' ? ['time' => time(), 'reason' => 'rollback_failed'] : $held);

            return self::record(['result' => 'failed', 'reason' => $w['reason'], 'url' => $url, 'trigger' => $trigger]);
        }
        if ($w['created']) {
            self::set('created_file', true);
        }
        $after = self::probe($url);
        if (!$after['ok']) {
            $back = $previous !== null
                ? HtaccessBlock::put($path, self::MARKER, $previous)
                : HtaccessBlock::remove($path, self::MARKER, $w['created']);
            $again = self::probe($url);
            $reason = $back['ok'] ? self::failure($after) : 'rollback_failed';
            self::set('paused', ['time' => time(), 'reason' => $reason]);

            return self::record([
                'result'  => 'rolled_back',
                'reason'  => $reason,
                'seen'    => $after['seen'],
                'seen_after_rollback' => $again['seen'],
                'url'     => $url,
                'trigger' => $trigger,
            ]);
        }
        self::set('paused', null); // the site answers with the new lines: the armed pause ends
        $expected = self::expected();
        $graded = HeaderDelivery::classify($expected, $after['page'], $after['page'], $after['file'], $after['comparison']);
        $file_rows = [];
        $arrived = 0;
        foreach ($graded['rows'] as $name => $row) {
            $file_rows[$name] = $row['file'];
            if (isset($expected[$name]) && $row['file']['result'] !== 'missing') {
                $arrived++;
            }
        }

        return self::record([
            'result'  => 'written',
            'reason'  => '',
            'hash'    => $hash,
            'url'     => $url,
            'file'    => $file_rows,
            'server_may_not_apply' => $arrived === 0,
            'trigger' => $trigger,
        ]);
    }

    private static function remove_locked(string $path, string $trigger): array
    {
        $state = self::state();
        $url = (string) ($state['url'] ?? '') ?: home_url('/');
        $r = HtaccessBlock::remove_checked($path, self::MARKER, [$url, get_stylesheet_uri()], !empty($state['created_file']));
        if (!$r['ok']) {
            return self::record(['result' => 'failed', 'reason' => $r['reason'], 'trigger' => $trigger]);
        }

        return self::record([
            'result'  => !empty($r['rolled_back']) ? 'rolled_back' : 'removed',
            'reason'  => !empty($r['rolled_back']) ? 'site_failed' : (!empty($r['checked']) ? '' : 'not_checked'),
            'trigger' => $trigger,
        ]);
    }

    /** Stores a measurement and returns it as measured, never a state read back (a failed write must not surface an older result). */
    private static function measured(array $check): array
    {
        self::set('check', $check);

        return $check;
    }

    /** @return array the measurement just made */
    private static function check_locked(): array
    {
        $canonical = Origin::canonical_url();
        $check = ['time' => time(), 'url' => $canonical['url'], 'page_cache' => \SFX\PageCache::detect()];
        if ($canonical['url'] === null) {
            return self::measured($check + ['result' => 'not_checked', 'reason' => $canonical['reason']]);
        }
        $url = $canonical['url'];
        $token = Origin::issue();
        $reference = Origin::fetch(Origin::with_param($url, Origin::PARAM, $token));
        if (($reference['headers_all'][strtolower(Origin::HEADER)][0] ?? '') !== $token) {
            return self::measured($check + ['result' => 'not_checked', 'reason' => 'origin']);
        }
        $reference_why = HeaderDelivery::usable($reference, 'page');
        if ($reference_why !== '') {
            return self::measured($check + ['result' => 'not_checked', 'reason' => $reference_why]); // a failing PHP answer proves nothing
        }
        Origin::fetch($url); // warm the cache; the next request is the measured one
        $page = Origin::fetch($url);
        $file = Origin::fetch(get_stylesheet_uri());
        $comparison = Origin::fetch(home_url('/sfx-security-header-missing-' . bin2hex(random_bytes(6))));
        $graded = HeaderDelivery::classify(self::expected(), $reference, $page, $file, $comparison);

        return self::measured($check + ['result' => 'checked', 'reason' => ''] + $graded + ['last_modified' => isset($page['headers_all']['last-modified'])]);
    }

    /** The origin-proven request pair before and after a write. */
    private static function probe(string $url): array
    {
        $token = Origin::issue();
        $page = Origin::fetch(Origin::with_param($url, Origin::PARAM, $token));
        $file = Origin::fetch(Origin::with_param(get_stylesheet_uri(), Origin::PARAM, $token));
        $comparison = Origin::fetch(home_url('/sfx-security-header-missing-' . bin2hex(random_bytes(6))));
        $seen = [];
        $page_why = HeaderDelivery::usable($page, 'page');
        if ($page_why !== '') {
            /* translators: 1: reason, 2: HTTP status */
            $seen[] = sprintf(__('page: %1$s (HTTP %2$d)', 'sfxtheme'), StatusPanel::reason($page_why), (int) $page['status']);
        } elseif (($page['headers_all'][strtolower(Origin::HEADER)][0] ?? '') !== $token) {
            /* translators: %d: HTTP status */
            $seen[] = sprintf(__('page: not from this site\'s PHP (HTTP %d)', 'sfxtheme'), (int) $page['status']);
        }
        $file_why = HeaderDelivery::usable($file, 'file');
        if ($file_why !== '') {
            /* translators: 1: reason, 2: HTTP status */
            $seen[] = sprintf(__('style.css: %1$s (HTTP %2$d)', 'sfxtheme'), StatusPanel::reason($file_why), (int) $file['status']);
        }
        $catch_all = HeaderDelivery::catch_all($comparison);
        if ($catch_all !== false) {
            $seen[] = $catch_all === true
                ? __('every address answers with a page', 'sfxtheme')
                /* translators: %d: HTTP status */
                : sprintf(__('comparison: no usable answer (HTTP %d)', 'sfxtheme'), (int) $comparison['status']);
        }

        return ['ok' => $seen === [] && $page['status'] === 200, 'seen' => implode('; ', $seen), 'page' => $page, 'file' => $file, 'comparison' => $comparison];
    }

    /** The state read past the object cache, so a write keeps entries another process stored (the pause). */
    /** @throws \RuntimeException when the row cannot be read: no write may then replace the state. */
    public static function stored(): array
    {
        return (array) (HtaccessBlock::fresh_option(self::STATE) ?? []);
    }

    /** Stores the outcome of a run; the same failure again keeps its first time. */
    private static function record(array $result): array
    {
        try {
            $state = self::stored();
        } catch (\RuntimeException $e) {
            return self::state(); // fail closed: never write a possibly stale copy over the pause
        }
        $last = (array) ($state['last'] ?? []);
        $now = time();
        $same = ($last['result'] ?? null) === $result['result'] && ($last['reason'] ?? null) === $result['reason'];
        $result['time'] = $now;
        $result['since'] = $same ? ($last['since'] ?? $now) : $now;
        $state['last'] = $result;
        if (isset($result['url'])) {
            $state['url'] = $result['url'];
        }
        if (in_array($result['result'], ['removed'], true)) {
            unset($state['created_file']);
        }
        update_option(self::STATE, $state, false);

        return $state;
    }

    /**
     * Stores the pause before the file changes, so a run that dies or cannot store its outcome
     * leaves no automatic retry behind (AC-15, risk pass gbhc8m3q). True only when the stored row
     * holds it.
     */
    private static function arm(): bool
    {
        self::set('paused', ['time' => time(), 'reason' => 'interrupted']);
        try {
            return (((array) (self::stored()['paused'] ?? []))['reason'] ?? '') === 'interrupted';
        } catch (\RuntimeException $e) {
            return false;
        }
    }

    private static function set(string $key, $value): array
    {
        try {
            $state = self::stored();
        } catch (\RuntimeException $e) {
            return self::state();
        }
        if ($value === null) {
            unset($state[$key]);
        } else {
            $state[$key] = $value;
        }
        update_option(self::STATE, $state, false);

        return $state;
    }
}
