<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function runAuthIntegrationTests(array &$stats): void
{
    runTestCase('Registrasi berhasil menyimpan hash password dan menolak plaintext', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $_SESSION = [];

        $res = registerUser($pdo, $config, 'budi_01', 'Rahasia123!', 'Rahasia123!');
        assertTrue($res['success'] === true, 'Registrasi valid harus berhasil');
        assertTrue(($res['user_id'] ?? 0) > 0, 'User ID harus dihasilkan');

        $row = $pdo->query("SELECT username, password_hash, created_at, updated_at FROM users WHERE username = 'budi_01'")->fetch();
        assertTrue(is_array($row), 'Data user harus ada di database');
        assertSame('budi_01', $row['username'], 'Username harus sesuai');
        assertTrue($row['password_hash'] !== 'Rahasia123!', 'Password asli tidak boleh disimpan');
        assertTrue(password_verify('Rahasia123!', $row['password_hash']), 'Password harus lolos password_verify');
        assertTrue($row['created_at'] !== '' && $row['updated_at'] !== '', 'Timestamp harus tercatat');
    }, $stats);

    runTestCase('Registrasi menolak username duplikat dan input tidak valid', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);

        $first = registerUser($pdo, $config, 'andi', 'Password123', 'Password123');
        assertTrue($first['success'] === true, 'Registrasi pertama harus berhasil');

        $dup = registerUser($pdo, $config, 'andi', 'Password456', 'Password456');
        assertTrue($dup['success'] === false, 'Username duplikat harus ditolak');

        $shortUser = registerUser($pdo, $config, 'ab', 'Password123', 'Password123');
        assertTrue($shortUser['success'] === false, 'Username < 3 karakter harus ditolak');

        $longUser = registerUser($pdo, $config, str_repeat('a', 51), 'Password123', 'Password123');
        assertTrue($longUser['success'] === false, 'Username > 50 karakter harus ditolak');

        $shortPass = registerUser($pdo, $config, 'user_ok', '1234567', '1234567');
        assertTrue($shortPass['success'] === false, 'Password < 8 karakter harus ditolak');

        $mismatch = registerUser($pdo, $config, 'user_ok', 'Password123', 'Password999');
        assertTrue($mismatch['success'] === false, 'Konfirmasi password tidak cocok harus ditolak');
    }, $stats);

    runTestCase('Registrasi ditolak ketika konfigurasi allow_registration = false', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(false);

        $res = registerUser($pdo, $config, 'calon_user', 'Password123', 'Password123');
        assertTrue($res['success'] === false, 'Registrasi harus ditolak saat dinonaktifkan');

        $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        assertSame(0, $count, 'Tidak boleh ada user tersimpan saat registrasi nonaktif');
    }, $stats);

    runTestCase('Login berhasil mengisi session dan memicu session regeneration', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $_SESSION = [];

        registerUser($pdo, $config, 'sari_dev', 'SecretPass99', 'SecretPass99');
        $oldToken = generateCsrfToken();

        $regenerated = false;
        $login = loginUser($pdo, 'sari_dev', 'SecretPass99', function () use (&$regenerated): void {
            $regenerated = true;
        });

        assertTrue($login['success'] === true, 'Login dengan kredensial benar harus berhasil');
        assertTrue($regenerated === true, 'Session regeneration wajib dipanggil saat login');
        assertTrue(isAuthenticated(), 'Status autentikasi session harus aktif');
        assertSame('sari_dev', currentUsername(), 'Username session harus sesuai');
        assertTrue(currentUserId() > 0, 'User ID session harus terisi');
        assertTrue(generateCsrfToken() !== $oldToken, 'CSRF token harus dirotasi setelah login');
    }, $stats);

    runTestCase('Login gagal menampilkan pesan umum tanpa membuka sesi', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $_SESSION = [];

        registerUser($pdo, $config, 'toni', 'CorrectPass1', 'CorrectPass1');

        $wrongPass = loginUser($pdo, 'toni', 'WrongPass1', static function (): void {});
        $unknownUser = loginUser($pdo, 'tidak_ada', 'CorrectPass1', static function (): void {});

        assertTrue($wrongPass['success'] === false, 'Password salah harus ditolak');
        assertTrue($unknownUser['success'] === false, 'Username tidak dikenal harus ditolak');
        assertSame($wrongPass['message'], $unknownUser['message'], 'Pesan kegagalan login harus umum & identik');
        assertTrue(!isAuthenticated(), 'Session tidak boleh terautentikasi saat login gagal');
    }, $stats);

    runTestCase('Logout menghapus status autentikasi session', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $_SESSION = [];

        registerUser($pdo, $config, 'rina', 'RinaPass123', 'RinaPass123');
        loginUser($pdo, 'rina', 'RinaPass123', static function (): void {});
        assertTrue(isAuthenticated(), 'User harus terautentikasi sebelum logout');

        logoutUser($config);
        assertTrue(!isAuthenticated(), 'User tidak boleh lagi terautentikasi setelah logout');
        assertSame(null, currentUserId(), 'currentUserId() harus null setelah logout');
    }, $stats);

    runTestCase('Middleware requireAuth menolak akses tanpa autentikasi', function (): void {
        $_SESSION = [];
        $blocked = false;

        try {
            requireAuth('/pages/login.php', function () use (&$blocked): void {
                $blocked = true;
            });
        } catch (RuntimeException $e) {
            // Diharapkan melempar exception setelah callback penolakan dipanggil
        }

        assertTrue($blocked === true, 'Akses tanpa session aktif wajib ditolak oleh requireAuth');
    }, $stats);

    runTestCase('Session regeneration PHP nyata menghasilkan session_id baru saat login', function (): void {
        $probePath = __DIR__ . '/session_regen_probe.php';
        $output = shell_exec('php ' . escapeshellarg($probePath));
        $decoded = json_decode((string) $output, true);

        assertTrue(is_array($decoded), 'Output CLI session test harus valid JSON');
        assertTrue(($decoded['before'] ?? '') !== '', 'Session ID awal tidak boleh kosong');
        assertTrue(($decoded['after'] ?? '') !== '', 'Session ID baru tidak boleh kosong');
        assertTrue($decoded['before'] !== $decoded['after'], 'Session ID wajib berubah setelah regenerateAuthSession()');
    }, $stats);

    runTestCase('HTTP check: halaman privat dashboard.php mengarahkan (302) ke login saat belum autentikasi', function (): void {
        $publicDir = realpath(dirname(__DIR__, 2) . '/public');
        assertTrue($publicDir !== false, 'Direktori public harus ditemukan');

        $port = 18923;
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open(
            sprintf('php -S 127.0.0.1:%d -t %s', $port, escapeshellarg($publicDir)),
            $descriptors,
            $pipes
        );
        assertTrue(is_resource($process), 'Server PHP uji harus dapat dijalankan');

        try {
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'follow_location' => 0,
                    'ignore_errors' => true,
                    'timeout' => 3,
                ],
            ]);

            $body = false;
            $headers = [];
            for ($i = 0; $i < 15; $i++) {
                $body = @file_get_contents("http://127.0.0.1:{$port}/pages/dashboard.php", false, $context);
                if ($body !== false && isset($http_response_header)) {
                    $headers = $http_response_header;
                    break;
                }
                usleep(100000);
            }

            assertTrue($body !== false, 'Server HTTP uji harus merespons');
            $headerText = implode("\n", $headers);
            assertTrue(str_contains($headerText, '302'), 'Dashboard tanpa login harus mengembalikan status 302');
            assertTrue(stripos($headerText, 'Location: /pages/login.php') !== false, 'Harus redirect ke /pages/login.php');
            assertTrue(!str_contains((string) $body, 'Dashboard Privat'), 'Konten privat tidak boleh bocor saat belum login');

            // Cek login.php dapat diakses (200) dan memiliki CSRF token field
            $loginBody = @file_get_contents("http://127.0.0.1:{$port}/pages/login.php", false, $context);
            $loginHeaders = implode("\n", $http_response_header ?? []);
            assertTrue(str_contains($loginHeaders, '200'), 'Halaman login harus mengembalikan 200 OK');
            assertTrue(str_contains((string) $loginBody, 'name="csrf_token"'), 'Form login wajib menyertakan csrf_token');

            // Cek logout.php tanpa session diarahkan ke login (302)
            $postContext = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'follow_location' => 0,
                    'ignore_errors' => true,
                    'timeout' => 3,
                ],
            ]);
            @file_get_contents("http://127.0.0.1:{$port}/actions/logout.php", false, $postContext);
            $logoutHeaders = implode("\n", $http_response_header ?? []);
            assertTrue(str_contains($logoutHeaders, '302'), 'Logout tanpa autentikasi harus ditolak/redirect 302');
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_terminate($process);
            proc_close($process);
        }
    }, $stats);
}
