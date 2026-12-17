<?php

declare(strict_types=1);

/**
 * Menghasilkan atau mengembalikan CSRF token aktif dalam session.
 */
function generateCsrfToken(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

/**
 * Memutar ulang CSRF token (dipanggil setelah login berhasil).
 */
function rotateCsrfToken(): string
{
    unset($_SESSION['_csrf_token']);
    return generateCsrfToken();
}

/**
 * Merender input HTML tersembunyi untuk CSRF token.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(generateCsrfToken()) . '">';
}

/**
 * Memverifikasi CSRF token dari request POST menggunakan perbandingan timing-safe.
 */
function verifyCsrfToken(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }

    $sessionToken = $_SESSION['_csrf_token'] ?? null;
    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

/**
 * Memastikan request menggunakan metode POST dan membawa CSRF token yang valid.
 */
function requirePostWithCsrf(string $fallbackRedirect): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        setFlash('error', 'Metode request tidak diizinkan.');
        redirectTo($fallbackRedirect);
    }

    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        http_response_code(403);
        setFlash('error', 'Permintaan tidak valid atau sesi telah kedaluwarsa. Silakan coba lagi.');
        redirectTo($fallbackRedirect);
    }
}
