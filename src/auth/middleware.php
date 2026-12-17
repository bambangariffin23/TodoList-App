<?php

declare(strict_types=1);

/**
 * Memeriksa apakah pengguna saat ini sudah terautentikasi pada session aktif.
 */
function isAuthenticated(): bool
{
    return isset($_SESSION['auth']['user_id']) && (int) $_SESSION['auth']['user_id'] > 0;
}

/**
 * Mengambil user_id dari session tervalidasi, atau null jika belum login.
 */
function currentUserId(): ?int
{
    if (!isAuthenticated()) {
        return null;
    }

    return (int) $_SESSION['auth']['user_id'];
}

/**
 * Mengambil username dari session tervalidasi, atau null jika belum login.
 */
function currentUsername(): ?string
{
    if (!isAuthenticated()) {
        return null;
    }

    return isset($_SESSION['auth']['username']) ? (string) $_SESSION['auth']['username'] : null;
}

/**
 * Middleware wajib untuk halaman/endpoint privat.
 * Mengarahkan ke halaman login jika belum terautentikasi dan mengembalikan user_id jika valid.
 */
function requireAuth(string $loginPath = '/pages/login.php', ?callable $onUnauthenticated = null): int
{
    $userId = currentUserId();
    if ($userId !== null) {
        return $userId;
    }

    if ($onUnauthenticated !== null) {
        $onUnauthenticated();
        throw new RuntimeException('Autentikasi diperlukan.');
    }

    setFlash('error', 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
    redirectTo($loginPath);
}

/**
 * Middleware untuk halaman tamu (login/register) agar pengguna yang sudah login diarahkan ke dashboard.
 */
function requireGuest(string $homePath = '/pages/dashboard.php', ?callable $onAuthenticated = null): void
{
    if (!isAuthenticated()) {
        return;
    }

    if ($onAuthenticated !== null) {
        $onAuthenticated();
        return;
    }

    redirectTo($homePath);
}
