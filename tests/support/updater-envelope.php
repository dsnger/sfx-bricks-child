<?php

declare(strict_types=1);

// A token envelope as UpdaterToken stores it, built independently from the spec's format
// (HKDF of wp_salt('auth'), kid, secretbox), so the tests pin the format, not the class's own helper.
function t_envelope(string $token, string $revision, string $salt = 'test-auth-salt'): array
{
    $key = hash_hkdf('sha256', $salt, 32, 'sfx_bricks_child_github_token/v1', '');
    $nonce = random_bytes(24);
    return [
        'v' => 1,
        'kid' => substr(hash_hmac('sha256', 'kid', $key), 0, 16),
        'nonce' => base64_encode($nonce),
        'cipher' => base64_encode(sodium_crypto_secretbox($token, $nonce, $key)),
        'revision' => $revision,
    ];
}
