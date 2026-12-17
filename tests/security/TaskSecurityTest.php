<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function runTaskSecurityTests(array &$stats): void
{
    runTestCase('Percobaan SQL injection pada input tugas disimpan aman oleh prepared statements', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userId = seedTestUser($pdo, $config, 'sqli_tester');

        $payloadTitle = "Tugas'; DROP TABLE tasks; --";
        $payloadDesc = "Deskripsi ' OR '1'='1";

        $res = createTask($pdo, $userId, $payloadTitle, $payloadDesc);
        assertTrue($res['success'] === true, 'Payload teks tetap disimpan aman sebagai data string');

        $tasks = getTasksByUser($pdo, $userId);
        assertSame(1, count($tasks), 'Tabel tasks tidak boleh rusak oleh payload SQLi');
        assertSame($payloadTitle, $tasks[0]['title'], 'Judul tersimpan apa adanya tanpa eksekusi SQL');
    }, $stats);

    runTestCase('Validasi deskripsi menolak panjang melebihi kapasitas TEXT (65535 byte)', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userId = seedTestUser($pdo, $config, 'desc_limit');

        $tooLong = str_repeat('a', 65536);
        $res = createTask($pdo, $userId, 'Judul Valid', $tooLong);
        assertTrue($res['success'] === false, 'Deskripsi > 65535 byte harus ditolak validasi');
    }, $stats);

    runTestCase('Penanganan error DB pada getTasksByUser melempar RuntimeException aman tanpa membocorkan SQL', function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        // Sengaja tidak membuat tabel tasks untuk memicu PDOException

        $caughtSafe = false;
        try {
            getTasksByUser($pdo, 1);
        } catch (RuntimeException $e) {
            $caughtSafe = !str_contains($e->getMessage(), 'SELECT') && !str_contains($e->getMessage(), 'SQLSTATE');
        }

        assertTrue($caughtSafe, 'getTasksByUser wajib membungkus PDOException menjadi RuntimeException aman');
    }, $stats);

    runTestCase('Endpoint aksi task wajib memakai requireAuth, requirePostWithCsrf, dan tidak membaca user_id dari input', function (): void {
        $actionFiles = [
            dirname(__DIR__, 2) . '/public/actions/task_create.php',
            dirname(__DIR__, 2) . '/public/actions/task_toggle.php',
            dirname(__DIR__, 2) . '/public/actions/task_delete.php',
        ];

        foreach ($actionFiles as $file) {
            $code = file_get_contents($file);
            assertTrue(is_string($code), 'File endpoint harus dapat dibaca: ' . basename($file));
            assertTrue(str_contains($code, 'requireAuth('), basename($file) . ' wajib memanggil requireAuth()');
            assertTrue(str_contains($code, 'requirePostWithCsrf('), basename($file) . ' wajib memanggil requirePostWithCsrf()');
            assertTrue(!str_contains($code, "\$_POST['user_id']"), basename($file) . ' dilarang mengambil user_id dari $_POST');
            assertTrue(!str_contains($code, "\$_GET['user_id']"), basename($file) . ' dilarang mengambil user_id dari $_GET');
        }
    }, $stats);

    runTestCase('HTTP check: endpoint POST tugas tanpa autentikasi ditolak dengan redirect 302 ke login', function (): void {
        $publicDir = realpath(dirname(__DIR__, 2) . '/public');
        assertTrue($publicDir !== false, 'Direktori public harus ditemukan');

        $port = 18924;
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
            $postContext = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                    'content' => 'title=Hack&task_id=1&user_id=1',
                    'follow_location' => 0,
                    'ignore_errors' => true,
                    'timeout' => 3,
                ],
            ]);

            // Tunggu server siap pada endpoint pertama
            $ready = false;
            for ($i = 0; $i < 15; $i++) {
                $resp = @file_get_contents("http://127.0.0.1:{$port}/actions/task_create.php", false, $postContext);
                if ($resp !== false && isset($http_response_header)) {
                    $ready = true;
                    break;
                }
                usleep(100000);
            }
            assertTrue($ready, 'Server HTTP uji harus merespons');

            foreach (['/actions/task_create.php', '/actions/task_toggle.php', '/actions/task_delete.php'] as $endpoint) {
                @file_get_contents("http://127.0.0.1:{$port}{$endpoint}", false, $postContext);
                $headers = implode("\n", $http_response_header ?? []);
                assertTrue(str_contains($headers, '302'), "{$endpoint} tanpa login harus mengembalikan 302");
                assertTrue(stripos($headers, 'Location: /pages/login.php') !== false, "{$endpoint} harus redirect ke /pages/login.php");
            }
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
