<?php

declare(strict_types=1);

namespace SFX;

/**
 * WAF/CDN challenge detection, shared by Site Check and Security Header: an
 * answer that is a challenge says nothing about the page behind it.
 */
final class Challenge
{
    /**
     * Headers: Cloudflare `cf-mitigated: challenge`; AWS WAF
     * `x-amzn-waf-action: challenge|captcha`. Body: Cloudflare's challenge
     * platform script and its "Just a moment..." interstitial, Sucuri's
     * CloudProxy JS challenge, Imperva/Incapsula's resource script.
     */
    private const BODY = [
        '#/cdn-cgi/challenge-platform/#',
        '#window\._cf_chl_opt#',
        '#<title>\s*Just a moment\.\.\.\s*</title>#i',
        '#sucuri_cloudproxy_js#',
        '#_Incapsula_Resource#',
    ];

    /** @param array<string, string> $headers lower-case names, scalar values */
    public static function detected(array $headers, string $body): bool
    {
        if (strtolower(trim($headers['cf-mitigated'] ?? '')) === 'challenge') {
            return true;
        }
        if (in_array(strtolower(trim($headers['x-amzn-waf-action'] ?? '')), ['challenge', 'captcha'], true)) {
            return true;
        }
        foreach (self::BODY as $pattern) {
            if (preg_match($pattern, $body) === 1) {
                return true;
            }
        }

        return false;
    }
}
