<?php

declare(strict_types=1);

/**
 * Pengujian E2E Phase 2 Live (HTTP + MariaDB 11):
 * 1. Pengaturan zona waktu pengguna (/pages/settings.php -> /actions/settings_update.php)
 * 2. CRUD Kategori (/pages/categories.php -> category_create, category_rename, category_delete)
 * 3. Buat tugas dengan kategori + deadline overdue & due today
 * 4. Banner pengingat deadline (tugas aktif overdue muncul; tugas selesai lewat deadline TIDAK muncul sebagai overdue)
 * 5. Edit tugas (/pages/task_edit.php -> /actions/task_update.php) & IDOR edit ditolak
 * 6. Filter Semua, Aktif, Selesai (/pages/dashboard.php?status=...)
 *
 * Cara jalan: php -d extension=pdo_mysql tests/e2e/Phase2FlowMariaDbTest.php
 */

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

function assertP2(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException('Phase 2 E2E Assertion failed: ' . $msg);
    }
}

class Phase2HttpClient
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'todo_p2_cookie_');
        if ($this->cookieFile === false) {
            throw new RuntimeException('Gagal membuat cookie file.');
        }
    }

    public function __destruct()
    {
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    /** @return array{status: int, effective_url: string, body: string} */
    public function get(string $path): array
    {
        return $this->request('GET', $path, []);
    }

    /** @param array<string, string|int> $fields
     *  @return array{status: int, effective_url: string, body: string} */
    public function post(string $path, array $fields): array
    {
        return $this->request('POST', $path, $fields);
    }

    /** @param array<string, string|int> $fields
     *  @return array{status: int, effective_url: string, body: string} */
    private function request(string $method, string $path, array $fields): array
    {
        $ch = curl_init($this->baseUrl . $path);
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

        $body = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $effectiveUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        return ['status' => $status, 'effective_url' => $effectiveUrl, 'body' => $body];
    }
}

function getCsrf(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/', $html, $m) === 1) {
        return $m[1];
    }
    throw new RuntimeException('CSRF token tidak ditemukan di halaman.');
}

$baseUrl = 'http://127.0.0.1:8080';
$config = loadAppConfig();
$pdo = getPdoConnection($config);

$suffix = bin2hex(random_bytes(3));
$userA = "p2_a_{$suffix}";
$userB = "p2_b_{$suffix}";
$pass = 'RahasiaP2Pass1';

$passed = 0;
$failed = 0;

$run = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$name}: {$e->getMessage()}\n";
    }
};

echo "=== Pengujian E2E Phase 2 Live (HTTP + MariaDB 11) ===\n\n";

$cA = new Phase2HttpClient($baseUrl);
$cB = new Phase2HttpClient($baseUrl);

try {
    // Setup 2 akun dan login keduanya
    foreach ([[$cA, $userA], [$cB, $userB]] as [$client, $uname]) {
        $reg = $client->get('/pages/register.php');
        $client->post('/actions/register.php', [
            'csrf_token' => getCsrf($reg['body']),
            'username' => $uname,
            'password' => $pass,
            'password_confirm' => $pass,
        ]);
        $log = $client->get('/pages/login.php');
        $client->post('/actions/login.php', [
            'csrf_token' => getCsrf($log['body']),
            'username' => $uname,
            'password' => $pass,
        ]);
    }

    $uidA = (int) $pdo->query("SELECT id FROM users WHERE username = '{$userA}'")->fetchColumn();
    $uidB = (int) $pdo->query("SELECT id FROM users WHERE username = '{$userB}'")->fetchColumn();

    $run('1. Pengaturan zona waktu pengguna tersimpan di user_settings MariaDB', function () use ($cA, $pdo, $uidA): void {
        $page = $cA->get('/pages/settings.php');
        assertP2($page['status'] === 200, 'Halaman settings harus 200');
        $res = $cA->post('/actions/settings_update.php', [
            'csrf_token' => getCsrf($page['body']),
            'timezone' => 'Asia/Makassar',
        ]);
        assertP2(str_contains($res['body'], 'Pengaturan zona waktu berhasil disimpan'), 'Flash sukses settings harus tampil');
        $tz = $pdo->query("SELECT timezone FROM user_settings WHERE user_id = {$uidA}")->fetchColumn();
        assertP2($tz === 'Asia/Makassar', 'Timezone Asia/Makassar harus tersimpan di MariaDB');

        // Kembalikan ke Asia/Jakarta untuk kemudahan uji jam berikut
        $cA->post('/actions/settings_update.php', [
            'csrf_token' => getCsrf($res['body']),
            'timezone' => 'Asia/Jakarta',
        ]);
    });

    $run('2. CRUD Kategori lengkap & hapus kategori tidak menghapus tugas', function () use ($cA, $pdo, $uidA): void {
        $catPage = $cA->get('/pages/categories.php');
        $res = $cA->post('/actions/category_create.php', [
            'csrf_token' => getCsrf($catPage['body']),
            'name' => 'Proyek Kampus',
        ]);
        assertP2(str_contains($res['body'], 'Proyek Kampus'), 'Kategori baru harus tampil');

        $catId = (int) $pdo->query("SELECT id FROM categories WHERE user_id = {$uidA} AND name = 'Proyek Kampus'")->fetchColumn();
        $resRen = $cA->post('/actions/category_rename.php', [
            'csrf_token' => getCsrf($res['body']),
            'category_id' => $catId,
            'name' => 'Proyek Kantor',
        ]);
        assertP2(str_contains($resRen['body'], 'Proyek Kantor'), 'Kategori rename harus tampil');

        // Buat tugas memakai kategori tersebut
        $dash = $cA->get('/pages/dashboard.php');
        $cA->post('/actions/task_create.php', [
            'csrf_token' => getCsrf($dash['body']),
            'title' => 'Tugas Berkategori',
            'description' => 'Catatan awal',
            'category_id' => $catId,
            'due_at' => '',
        ]);

        // Hapus kategori -> tugas tetap ada dengan category_id NULL
        $catPage2 = $cA->get('/pages/categories.php');
        $cA->post('/actions/category_delete.php', [
            'csrf_token' => getCsrf($catPage2['body']),
            'category_id' => $catId,
        ]);

        $taskRow = $pdo->query("SELECT category_id FROM tasks WHERE user_id = {$uidA} AND title = 'Tugas Berkategori'")->fetch();
        assertP2(is_array($taskRow) && $taskRow['category_id'] === null, 'Tugas harus tetap ada dengan category_id NULL setelah kategori dihapus');
    });

    $run('3. Banner pengingat menampilkan tugas aktif overdue/hari ini dan TIDAK menandai tugas selesai sebagai overdue', function () use ($cA, $pdo, $uidA): void {
        $nowJakarta = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $pastDue = $nowJakarta->modify('-2 hours')->format('Y-m-d\TH:i');
        $todayLater = $nowJakarta->format('Y-m-d') . 'T23:59';

        $dash = $cA->get('/pages/dashboard.php');
        $cA->post('/actions/task_create.php', [
            'csrf_token' => getCsrf($dash['body']),
            'title' => 'Aktif Terlambat',
            'description' => '',
            'category_id' => '',
            'due_at' => $pastDue,
        ]);

        $dash2 = $cA->get('/pages/dashboard.php');
        $cA->post('/actions/task_create.php', [
            'csrf_token' => getCsrf($dash2['body']),
            'title' => 'Selesai Terlambat',
            'description' => '',
            'category_id' => '',
            'due_at' => $pastDue,
        ]);

        // Tandai 'Selesai Terlambat' menjadi selesai
        $doneId = (int) $pdo->query("SELECT id FROM tasks WHERE user_id = {$uidA} AND title = 'Selesai Terlambat'")->fetchColumn();
        $dash3 = $cA->get('/pages/dashboard.php');
        $cA->post('/actions/task_toggle.php', [
            'csrf_token' => getCsrf($dash3['body']),
            'task_id' => $doneId,
            'status' => 'all',
        ]);

        // Buat juga tugas aktif jatuh tempo hari ini (jika sekarang belum 23:59)
        if ($nowJakarta->format('H:i') < '23:58') {
            $dash4 = $cA->get('/pages/dashboard.php');
            $cA->post('/actions/task_create.php', [
                'csrf_token' => getCsrf($dash4['body']),
                'title' => 'Aktif Jatuh Tempo Hari Ini',
                'description' => '',
                'category_id' => '',
                'due_at' => $todayLater,
            ]);
        }

        $finalDash = $cA->get('/pages/dashboard.php');
        assertP2(str_contains($finalDash['body'], '1 tugas melewati deadline'), 'Hanya 1 tugas aktif overdue yang boleh tampil di banner');
        assertP2(str_contains($finalDash['body'], 'Aktif Terlambat'), 'Judul tugas overdue harus muncul');
        // Pastikan 'Selesai Terlambat' tidak berada di dalam reminder banner
        $bannerEndPos = strpos($finalDash['body'], 'id="form-tambah-tugas"');
        assertP2($bannerEndPos !== false, 'Form tambah tugas harus ada');
        $bannerArea = substr($finalDash['body'], 0, $bannerEndPos);
        assertP2(!str_contains($bannerArea, 'Selesai Terlambat'), 'Tugas selesai dilarang tampil di banner overdue');
    });

    $run('4. Edit tugas berhasil dan percobaan edit tugas akun lain (IDOR) ditolak', function () use ($cA, $cB, $pdo, $uidA): void {
        $taskId = (int) $pdo->query("SELECT id FROM tasks WHERE user_id = {$uidA} AND title = 'Tugas Berkategori'")->fetchColumn();
        $editPage = $cA->get('/pages/task_edit.php?id=' . $taskId);
        assertP2($editPage['status'] === 200 && str_contains($editPage['body'], 'Tugas Berkategori'), 'Halaman edit harus terbuka untuk pemilik');

        $res = $cA->post('/actions/task_update.php', [
            'csrf_token' => getCsrf($editPage['body']),
            'task_id' => $taskId,
            'title' => 'Tugas Sudah Diedit',
            'description' => 'Deskripsi baru',
            'category_id' => '',
            'due_at' => '2026-12-30T15:00',
        ]);
        assertP2(str_contains($res['body'], 'Tugas Sudah Diedit'), 'Judul baru hasil edit harus tampil');

        // Akun B mencoba buka edit atau update tugas Akun A
        $idorPage = $cB->get('/pages/task_edit.php?id=' . $taskId);
        assertP2(str_contains($idorPage['effective_url'], '/pages/dashboard.php'), 'Akses halaman edit milik akun lain harus dialihkan');

        $dashB = $cB->get('/pages/dashboard.php');
        $idorPost = $cB->post('/actions/task_update.php', [
            'csrf_token' => getCsrf($dashB['body']),
            'task_id' => $taskId,
            'title' => 'Hacked Title',
        ]);
        assertP2(str_contains($idorPost['body'], 'Tugas tidak ditemukan atau tidak dapat diakses'), 'POST edit lintas akun wajib ditolak');
    });

    $run('5. Filter Semua, Aktif, dan Selesai di dashboard memfilter tampilan dengan benar', function () use ($cA): void {
        $all = $cA->get('/pages/dashboard.php?status=all');
        assertP2(str_contains($all['body'], 'Tugas Sudah Diedit') && str_contains($all['body'], 'Selesai Terlambat'), 'Filter Semua menampilkan aktif & selesai');

        $active = $cA->get('/pages/dashboard.php?status=active');
        assertP2(str_contains($active['body'], 'Tugas Sudah Diedit'), 'Filter Aktif menampilkan tugas aktif');
        assertP2(!str_contains($active['body'], 'Tugas Selesai ('), 'Filter Aktif tidak menampilkan kelompok Tugas Selesai');

        $completed = $cA->get('/pages/dashboard.php?status=completed');
        assertP2(str_contains($completed['body'], 'Selesai Terlambat'), 'Filter Selesai menampilkan tugas selesai');
        assertP2(!str_contains($completed['body'], 'Tugas Aktif ('), 'Filter Selesai tidak menampilkan kelompok Tugas Aktif');
    });
} finally {
    $cleanup = $pdo->prepare('DELETE FROM users WHERE username IN (?, ?)');
    $cleanup->execute([$userA, $userB]);
}

echo "\nRingkasan E2E Phase 2 MariaDB 11: {$passed} lulus, {$failed} gagal.\n";
exit($failed > 0 ? 1 : 0);
