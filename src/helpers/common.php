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
 * Mengonversi input deadline pengguna (di zona waktu pengguna) menjadi DATETIME
 * penyimpanan aplikasi (Asia/Jakarta). Input kosong menghasilkan null.
 *
 * @return array{valid: bool, due_at: ?string, message: string}
 */
function parseUserDueAt(?string $input, string $userTimezone = 'Asia/Jakarta'): array
{
    if ($input === null) {
        return ['valid' => true, 'due_at' => null, 'message' => ''];
    }

    $trimmed = trim($input);
    if ($trimmed === '') {
        return ['valid' => true, 'due_at' => null, 'message' => ''];
    }

    $tzName = in_array($userTimezone, timezone_identifiers_list(), true)
        ? $userTimezone
        : 'Asia/Jakarta';
    $userTz = new DateTimeZone($tzName);
    $storageTz = new DateTimeZone('Asia/Jakarta');

    $formats = ['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'];
    $parsed = null;

    foreach ($formats as $format) {
        $dt = DateTimeImmutable::createFromFormat('!' . $format, $trimmed, $userTz);
        $errors = DateTimeImmutable::getLastErrors();
        $hasErrors = is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);
        if ($dt instanceof DateTimeImmutable && !$hasErrors) {
            $parsed = $dt;
            break;
        }
    }

    if ($parsed === null) {
        return [
            'valid' => false,
            'due_at' => null,
            'message' => 'Format deadline tidak valid.',
        ];
    }

    return [
        'valid' => true,
        'due_at' => $parsed->setTimezone($storageTz)->format('Y-m-d H:i:s'),
        'message' => '',
    ];
}

/**
 * Mengubah DATETIME penyimpanan aplikasi (Asia/Jakarta) ke zona waktu pengguna untuk tampilan.
 */
function formatDateTimeForUser(?string $storedDateTime, string $userTimezone = 'Asia/Jakarta', string $format = 'd M Y H:i'): string
{
    if ($storedDateTime === null || trim($storedDateTime) === '') {
        return '';
    }

    $tzName = in_array($userTimezone, timezone_identifiers_list(), true)
        ? $userTimezone
        : 'Asia/Jakarta';
    $storageTz = new DateTimeZone('Asia/Jakarta');
    $userTz = new DateTimeZone($tzName);

    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $storedDateTime, $storageTz);
    if (!$dt instanceof DateTimeImmutable) {
        return $storedDateTime;
    }

    return $dt->setTimezone($userTz)->format($format);
}

/**
 * Memformat DATETIME penyimpanan aplikasi (Asia/Jakarta) untuk nilai input datetime-local pengguna.
 */
function formatDateTimeLocalInput(?string $storedDateTime, string $userTimezone = 'Asia/Jakarta'): string
{
    return formatDateTimeForUser($storedDateTime, $userTimezone, 'Y-m-d\TH:i');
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
