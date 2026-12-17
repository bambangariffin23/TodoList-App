<?php

declare(strict_types=1);

/**
 * Pengujian End-to-End (E2E) nyata terhadap HTTP server aplikasi & MariaDB 11:
 * - Registrasi dua akun berbeda
 * - Login & Logout dengan session cookie & CSRF token dari HTML form
 * - Create, Read, Toggle (selesai -> aktifkan kembali -> selesai), Urutan Aktif di atas Selesai, Delete
 * - Isolasi data antar dua akun & pencegahan akses lintas akun (IDOR) melalui HTTP
 *
 * Cara jalan: php -d extension=pdo_mysql tests/e2e/MvpFlowMariaDbTest.php
 */

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

function assertCond(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException('E2E Assertion failed: ' . $msg);
    }
}

/**
 * Helper HTTP client menggunakan cURL dengan cookie jar per pengguna (simulasi sesi browser nyata).
 */
class BrowserSessionClient
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'todo_e2e_cookie_');
        if ($this->cookieFile === false) {
            throw new RuntimeException('Gagal membuat cookie file sementara.');
        }
    }

    public function __destruct()
    {
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    /**
     * @return array{status: int, effective_url: string, body: string}
     */
    public function get(string $path): array
    {
        return $this->request('GET', $path, []);
    }

    /**
     * @param array<string, string|int> $fields
     * @return array{status: int, effective_url: string, body: string}
     */
    public function post(string $path, array $fields): array
    {
        return $this->request('POST', $path, $fields);
    }

    /**
     * @param array<string, string|int> $fields
     * @return array{status: int, effective_url: string, body: string}
     */
    private function request(string $method, string $path, array $fields): array
    {
        $ch = curl_init($this->baseUrl . $path);
        if ($ch === false) {
            throw new RuntimeException('Gagal menginisialisasi cURL.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_TIMEOUT => 10,
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
        }

        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('HTTP request gagal: ' . $err);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $effectiveUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        return [
            'status' => $status,
            'effective_url' => $effectiveUrl,
            'body' => (string) $body,
        ];
    }
}

function extractCsrfFromHtml(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/', $html, $matches) === 1) {
        return $matches[1];
    }
    throw new RuntimeException('CSRF token tidak ditemukan di HTML form.');
}

function extractTaskIdByTitle(PDO $pdo, int $userId, string $title): int
{
    $stmt = $pdo->prepare('SELECT id FROM tasks WHERE user_id = :uid AND title = :title LIMIT 1');
    $stmt->execute([':uid' => $userId, ':title' => $title]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        throw new RuntimeException("Task '{$title}' tidak ditemukan di MariaDB.");
    }
    return (int) $id;
}

$baseUrl = 'http://127.0.0.1:8080';
$config = loadAppConfig();
$pdo = getPdoConnection($config);

$suffix = bin2hex(random_bytes(3));
$user1 = "e2e_satu_{$suffix}";
$user2 = "e2e_dua_{$suffix}";
$pass = 'RahasiaUji123';

$passed = 0;
$failed = 0;

$run = static function (string $title, callable $fn) use (&$passed, &$failed): void {
    try {
        $fn();
        $passed++;
        echo "[PASS] {$title}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$title}: {$e->getMessage()}\n";
    }
};

echo "=== Pengujian E2E Live (HTTP + MariaDB 11) ===\n\n";

$client1 = new BrowserSessionClient($baseUrl);
$client2 = new BrowserSessionClient($baseUrl);

try {
    $run('1. Registrasi dua akun baru melalui form /pages/register.php -> /actions/register.php', function () use ($client1, $client2, $user1, $user2, $pass, $pdo): void {
        $regPage1 = $client1->get('/pages/register.php');
        assertCond($regPage1['status'] === 200, 'Halaman register akun 1 harus 200');
        $csrf1 = extractCsrfFromHtml($regPage1['body']);

        $res1 = $client1->post('/actions/register.php', [
            'csrf_token' => $csrf1,
            'username' => $user1,
            'password' => $pass,
            'password_confirm' => $pass,
        ]);
        assertCond(str_contains($res1['effective_url'], '/pages/login.php'), 'Registrasi sukses harus redirect ke login');
        assertCond(str_contains($res1['body'], 'Registrasi berhasil'), 'Flash sukses registrasi harus tampil');

        $regPage2 = $client2->get('/pages/register.php');
        $csrf2 = extractCsrfFromHtml($regPage2['body']);
        $res2 = $client2->post('/actions/register.php', [
            'csrf_token' => $csrf2,
            'username' => $user2,
            'password' => $pass,
            'password_confirm' => $pass,
        ]);
        assertCond(str_contains($res2['effective_url'], '/pages/login.php'), 'Registrasi akun 2 harus redirect ke login');

        $count = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE username IN ('{$user1}', '{$user2}')")->fetchColumn();
        assertCond($count === 2, 'Kedua akun harus tersimpan di MariaDB');
    });

    $run('2. Login akun 1 berhasil masuk ke dashboard privat', function () use ($client1, $user1, $pass): void {
        $loginPage = $client1->get('/pages/login.php');
        $csrf = extractCsrfFromHtml($loginPage['body']);

        $res = $client1->post('/actions/login.php', [
            'csrf_token' => $csrf,
            'username' => $user1,
            'password' => $pass,
        ]);
        assertCond(str_contains($res['effective_url'], '/pages/dashboard.php'), 'Login sukses harus menuju dashboard');
        assertCond(str_contains($res['body'], $user1), 'Username harus tampil di dashboard');
        assertCond(str_contains($res['body'], 'Belum ada tugas tercatat'), 'Empty state awal harus tampil');
    });

    $run('3. Membuat beberapa tugas untuk akun 1', function () use ($client1, $pdo, $user1): void {
        foreach (['Tugas Pertama', 'Tugas Kedua', 'Tugas Ketiga'] as $idx => $title) {
            $dash = $client1->get('/pages/dashboard.php');
            $csrf = extractCsrfFromHtml($dash['body']);
            $res = $client1->post('/actions/task_create.php', [
                'csrf_token' => $csrf,
                'title' => $title,
                'description' => 'Deskripsi ' . $title,
            ]);
            assertCond(str_contains($res['effective_url'], '/pages/dashboard.php'), 'Create task harus kembali ke dashboard');
            assertCond(str_contains($res['body'], 'Tugas berhasil ditambahkan'), 'Feedback tambah tugas harus muncul');
            if ($idx < 2) {
                usleep(1100000); // pastikan created_at berbeda detik di DATETIME MariaDB
            }
        }

        $dash = $client1->get('/pages/dashboard.php');
        assertCond(str_contains($dash['body'], 'Aktif (3)'), 'Harus ada 3 tugas aktif');
    });

    $user1Id = (int) $pdo->query("SELECT id FROM users WHERE username = '{$user1}'")->fetchColumn();

    $run('4. Menyelesaikan tugas dan memeriksa perubahan status & completed_at di MariaDB', function () use ($client1, $pdo, $user1Id): void {
        $taskId = extractTaskIdByTitle($pdo, $user1Id, 'Tugas Kedua');
        $dash = $client1->get('/pages/dashboard.php');
        $csrf = extractCsrfFromHtml($dash['body']);

        $res = $client1->post('/actions/task_toggle.php', [
            'csrf_token' => $csrf,
            'task_id' => $taskId,
        ]);
        assertCond(str_contains($res['body'], 'Tugas ditandai selesai'), 'Feedback selesai harus tampil');
        assertCond(str_contains($res['body'], 'Tugas Aktif (2)'), 'Tugas aktif harus menjadi 2');
        assertCond(str_contains($res['body'], 'Tugas Selesai (1)'), 'Tugas selesai harus menjadi 1');

        $row = $pdo->query("SELECT is_completed, completed_at FROM tasks WHERE id = {$taskId}")->fetch();
        assertCond((int) $row['is_completed'] === 1 && $row['completed_at'] !== null, 'MariaDB wajib mencatat is_completed=1 dan completed_at');
    });

    $run('5. Mengaktifkan kembali tugas dan memastikan completed_at kembali NULL', function () use ($client1, $pdo, $user1Id): void {
        $taskId = extractTaskIdByTitle($pdo, $user1Id, 'Tugas Kedua');
        $dash = $client1->get('/pages/dashboard.php');
        $csrf = extractCsrfFromHtml($dash['body']);

        $res = $client1->post('/actions/task_toggle.php', [
            'csrf_token' => $csrf,
            'task_id' => $taskId,
        ]);
        assertCond(str_contains($res['body'], 'Tugas diaktifkan kembali'), 'Feedback aktifkan kembali harus tampil');
        assertCond(str_contains($res['body'], 'Tugas Aktif (3)'), 'Tugas aktif harus kembali 3');

        $row = $pdo->query("SELECT is_completed, completed_at FROM tasks WHERE id = {$taskId}")->fetch();
        assertCond((int) $row['is_completed'] === 0 && $row['completed_at'] === null, 'MariaDB wajib mengosongkan completed_at menjadi NULL');
    });

    $run('6. Memastikan tugas aktif tampil sebelum tugas selesai di halaman dashboard', function () use ($client1, $pdo, $user1Id): void {
        $taskFirstId = extractTaskIdByTitle($pdo, $user1Id, 'Tugas Pertama');
        $dash = $client1->get('/pages/dashboard.php');
        $csrf = extractCsrfFromHtml($dash['body']);

        $res = $client1->post('/actions/task_toggle.php', [
            'csrf_token' => $csrf,
            'task_id' => $taskFirstId,
        ]);

        $posActiveGroup = strpos($res['body'], 'Tugas Aktif (2)');
        $posCompletedGroup = strpos($res['body'], 'Tugas Selesai (1)');
        $posKetiga = strpos($res['body'], 'Tugas Ketiga');
        $posKedua = strpos($res['body'], 'Tugas Kedua');
        $posPertama = strpos($res['body'], 'Tugas Pertama');

        assertCond($posActiveGroup !== false && $posCompletedGroup !== false, 'Kedua kelompok harus tampil');
        assertCond($posActiveGroup < $posCompletedGroup, 'Kelompok tugas aktif harus di atas tugas selesai');
        assertCond($posKetiga < $posKedua && $posKedua < $posPertama, 'Urutan harus Tugas Ketiga -> Tugas Kedua -> Tugas Pertama (selesai)');
    });

    $run('7. Menghapus tugas melalui endpoint POST dan memastikan hilang dari dashboard & MariaDB', function () use ($client1, $pdo, $user1Id): void {
        $taskFirstId = extractTaskIdByTitle($pdo, $user1Id, 'Tugas Pertama');
        $dash = $client1->get('/pages/dashboard.php');
        $csrf = extractCsrfFromHtml($dash['body']);

        $res = $client1->post('/actions/task_delete.php', [
            'csrf_token' => $csrf,
            'task_id' => $taskFirstId,
        ]);
        assertCond(str_contains($res['body'], 'Tugas berhasil dihapus'), 'Feedback hapus harus tampil');
        assertCond(!str_contains($res['body'], 'Tugas Pertama'), 'Tugas terhapus tidak boleh tampil lagi');

        $exists = $pdo->query("SELECT COUNT(*) FROM tasks WHERE id = {$taskFirstId}")->fetchColumn();
        assertCond((int) $exists === 0, 'Tugas harus terhapus dari MariaDB');
    });

    $run('8. Logout akun 1 dan verifikasi dashboard kembali memblokir akses', function () use ($client1): void {
        $dash = $client1->get('/pages/dashboard.php');
        $csrf = extractCsrfFromHtml($dash['body']);
        $res = $client1->post('/actions/logout.php', ['csrf_token' => $csrf]);
        assertCond(str_contains($res['effective_url'], '/pages/login.php'), 'Logout harus mengarahkan ke login');

        $blocked = $client1->get('/pages/dashboard.php');
        assertCond(str_contains($blocked['effective_url'], '/pages/login.php'), 'Akses dashboard pasca logout harus ditolak');
    });

    $run('9. Login akun 2, pastikan isolasi data antar akun dan penolakan akses lintas akun (IDOR)', function () use ($client2, $pdo, $user1Id, $user2, $pass): void {
        $loginPage = $client2->get('/pages/login.php');
        $csrf = extractCsrfFromHtml($loginPage['body']);
        $res = $client2->post('/actions/login.php', [
            'csrf_token' => $csrf,
            'username' => $user2,
            'password' => $pass,
        ]);
        assertCond(str_contains($res['effective_url'], '/pages/dashboard.php'), 'Akun 2 harus berhasil login ke dashboard');
        assertCond(!str_contains($res['body'], 'Tugas Kedua') && !str_contains($res['body'], 'Tugas Ketiga'), 'Akun 2 dilarang melihat tugas Akun 1');

        // Akun 2 membuat tugas sendiri
        $csrf2 = extractCsrfFromHtml($res['body']);
        $afterCreate = $client2->post('/actions/task_create.php', [
            'csrf_token' => $csrf2,
            'title' => 'Tugas Milik Akun Dua',
            'description' => '',
        ]);
        assertCond(str_contains($afterCreate['body'], 'Tugas Milik Akun Dua'), 'Akun 2 harus melihat tugasnya sendiri');
        assertCond(!str_contains($afterCreate['body'], 'Tugas Ketiga'), 'Tugas Akun 1 tetap tidak boleh terlihat');

        // Akun 2 mencoba memanipulasi tugas milik Akun 1 melalui HTTP POST
        $victimTaskId = extractTaskIdByTitle($pdo, $user1Id, 'Tugas Ketiga');
        $csrfAttack = extractCsrfFromHtml($afterCreate['body']);
        $attackRes = $client2->post('/actions/task_delete.php', [
            'csrf_token' => $csrfAttack,
            'task_id' => $victimTaskId,
        ]);
        assertCond(str_contains($attackRes['body'], 'Tugas tidak ditemukan atau tidak dapat diakses'), 'IDOR delete oleh Akun 2 wajib ditolak');

        $stillExists = (int) $pdo->query("SELECT COUNT(*) FROM tasks WHERE id = {$victimTaskId}")->fetchColumn();
        assertCond($stillExists === 1, 'Tugas milik Akun 1 wajib tetap utuh di MariaDB');
    });
} finally {
    // Bersihkan akun uji dari MariaDB (ON DELETE CASCADE otomatis menghapus tugas uji)
    $cleanup = $pdo->prepare('DELETE FROM users WHERE username IN (?, ?)');
    $cleanup->execute([$user1, $user2]);
}

echo "\nRingkasan E2E MariaDB 11: {$passed} lulus, {$failed} gagal.\n";
exit($failed > 0 ? 1 : 0);
