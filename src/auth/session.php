<?php

declare(strict_types=1);

/**
 * Memulai PHP session dengan cookie flags keamanan (HttpOnly, SameSite, Secure adaptif HTTPS).
 */
function startAppSession(array $config): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sessionConfig = $config['session'] ?? [];
    $name = (string) ($sessionConfig['name'] ?? 'todolist_sess');
    $lifetime = (int) ($sessionConfig['lifetime'] ?? 7200);
    $samesite = (string) ($sessionConfig['samesite'] ?? 'Lax');
    $isHttps = isHttpsRequest();

    if (!headers_sent()) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        session_name($name);
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => $samesite,
        ]);

        session_start();
    }
}

/**
 * Meregenerasi session ID setelah login berhasil untuk mencegah session fixation.
 */
function regenerateAuthSession(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }

    return session_regenerate_id(true);
}

/**
 * Menghapus seluruh data session dan menghapus cookie session di browser.
 */
function destroyAppSession(array $config): void
{
    $_SESSION = [];

    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    if (ini_get('session.use_cookies') && !headers_sent()) {
        $params = session_get_cookie_params();
        $sessionConfig = $config['session'] ?? [];
        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'] ?? '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool) ($params['secure'] ?? isHttpsRequest()),
                'httponly' => true,
                'samesite' => (string) ($params['samesite'] ?? ($sessionConfig['samesite'] ?? 'Lax')),
            ]
        );
    }

    session_destroy();
}
