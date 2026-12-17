<?php

declare(strict_types=1);

/**
 * Melakukan HTML escaping untuk mencegah XSS pada seluruh output dinamis.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Mengembalikan timestamp waktu saat ini dalam format DATETIME SQL (sesuai zona waktu aplikasi).
 */
function nowDateTime(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * Mendeteksi apakah request saat ini berjalan melalui HTTPS (termasuk di balik reverse proxy).
 */
function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }

    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $proto = strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
        return $proto === 'https';
    }

    return false;
}

/**
 * Menghitung base path relatif terhadap webroot agar redirect & link bekerja baik di root domain maupun subfolder.
 */
function getBasePath(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));

    foreach (['/pages/', '/actions/'] as $segment) {
        $pos = strpos($scriptName, $segment);
        if ($pos !== false) {
            return rtrim(substr($scriptName, 0, $pos), '/');
        }
    }

    $dir = str_replace('\\', '/', dirname($scriptName));
    return ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');
}

/**
 * Membangun path URL aplikasi internal.
 */
function appPath(string $relativePath): string
{
    $clean = '/' . ltrim($relativePath, '/');
    return getBasePath() . $clean;
}

/**
 * Melakukan redirect HTTP dan menghentikan eksekusi skrip.
 */
function redirectTo(string $relativePath, int $statusCode = 302): never
{
    header('Location: ' . appPath($relativePath), true, $statusCode);
    exit;
}

/**
 * Menyimpan pesan flash sementara pada session.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil lalu menghapus pesan flash dari session.
 */
function consumeFlash(): ?array
{
    if (!isset($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        return null;
    }

    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

/**
 * Menyimpan input non-sensitif (misalnya username) sementara untuk repopulate form.
 */
function setOldInput(array $data): void
{
    $_SESSION['_old'] = $data;
}

/**
 * Mengambil lalu menghapus nilai input lama dari session.
 */
function consumeOldInput(string $key, string $default = ''): string
{
    if (!isset($_SESSION['_old']) || !is_array($_SESSION['_old'])) {
        return $default;
    }

    $value = (string) ($_SESSION['_old'][$key] ?? $default);
    unset($_SESSION['_old'][$key]);
    return $value;
}
