<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function runAuthSecurityTests(array &$stats): void
{
    runTestCase('CSRF token generation dan timing-safe verification bekerja sesuai aturan', function (): void {
        $_SESSION = [];

        $token = generateCsrfToken();
        assertSame(64, strlen($token), 'CSRF token harus 64 hex karakter (32 byte)');
        assertTrue(verifyCsrfToken($token), 'Token yang sesuai harus valid');
        assertTrue(!verifyCsrfToken(null), 'Token null harus ditolak');
        assertTrue(!verifyCsrfToken(''), 'Token kosong harus ditolak');
        assertTrue(!verifyCsrfToken('invalid_token'), 'Token palsu harus ditolak');

        $rotated = rotateCsrfToken();
        assertTrue($rotated !== $token, 'Rotasi CSRF harus menghasilkan token baru');
        assertTrue(!verifyCsrfToken($token), 'Token lama tidak boleh berlaku setelah rotasi');
        assertTrue(verifyCsrfToken($rotated), 'Token baru setelah rotasi harus valid');
    }, $stats);

    runTestCase('Percobaan SQL injection pada username ditolak aman oleh prepared statements', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $_SESSION = [];

        registerUser($pdo, $config, 'admin_user', 'VeryStrongPass1', 'VeryStrongPass1');

        $sqliLogin = loginUser($pdo, "' OR '1'='1", 'apapun', static function (): void {});
        assertTrue($sqliLogin['success'] === false, 'Payload SQLi pada login tidak boleh melewati autentikasi');
        assertTrue(!isAuthenticated(), 'Session harus tetap tidak terautentikasi');

        $sqliReg = registerUser($pdo, $config, "bad' OR 1=1--", 'VeryStrongPass1', 'VeryStrongPass1');
        assertTrue($sqliReg['success'] === false, 'Payload SQLi pada username registrasi harus ditolak validasi');
    }, $stats);

    runTestCase('Helper escaping e() menetralkan payload XSS', function (): void {
        $payload = '<script>alert("xss")</script>';
        $escaped = e($payload);

        assertTrue(!str_contains($escaped, '<script>'), 'Tag script mentah tidak boleh muncul setelah escaping');
        assertTrue(str_contains($escaped, '&lt;script&gt;'), 'Karakter HTML harus ter-escape');
    }, $stats);

    runTestCase('Login menolak password terlalu panjang (>1024 byte) dengan pesan umum', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        registerUser($pdo, $config, 'longpass_user', 'ValidPass123', 'ValidPass123');

        $res = loginUser($pdo, 'longpass_user', str_repeat('x', 1025), static function (): void {});
        assertTrue($res['success'] === false, 'Password > 1024 byte harus ditolak');
        assertSame('Username atau password salah.', $res['message'], 'Pesan harus tetap umum');
    }, $stats);
}
