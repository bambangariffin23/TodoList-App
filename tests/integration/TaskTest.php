<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function seedTestUser(PDO $pdo, array $config, string $username): int
{
    $res = registerUser($pdo, $config, $username, 'Password123', 'Password123');
    assertTrue($res['success'] === true, "Seed user {$username} harus berhasil");
    return (int) $res['user_id'];
}

function runTaskIntegrationTests(array &$stats): void
{
    runTestCase('Create task mengikat user_id, otomatis aktif, dan memvalidasi judul', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userId = seedTestUser($pdo, $config, 'pemilik_1');

        $res = createTask($pdo, $userId, '  Belajar PDO  ', '  Catatan tugas  ');
        assertTrue($res['success'] === true, 'Pembuatan tugas valid harus berhasil');
        $taskId = (int) ($res['task_id'] ?? 0);
        assertTrue($taskId > 0, 'Task ID harus dihasilkan');

        $stmt = $pdo->prepare('SELECT * FROM tasks WHERE id = :id');
        $stmt->execute([':id' => $taskId]);
        $row = $stmt->fetch();

        assertTrue(is_array($row), 'Tugas harus tersimpan di DB');
        assertSame($userId, (int) $row['user_id'], 'user_id tugas harus terikat ke pemilik');
        assertSame('Belajar PDO', $row['title'], 'Judul harus di-trim');
        assertSame('Catatan tugas', $row['description'], 'Deskripsi harus di-trim');
        assertSame(0, (int) $row['is_completed'], 'Tugas baru wajib otomatis aktif (0)');
        assertSame(null, $row['completed_at'], 'completed_at tugas baru wajib NULL');
        assertTrue($row['created_at'] !== '' && $row['updated_at'] !== '', 'Timestamp wajib terisi');

        // Deskripsi kosong menjadi NULL
        $noDesc = createTask($pdo, $userId, 'Tanpa deskripsi', '   ');
        assertTrue($noDesc['success'] === true, 'Tugas tanpa deskripsi harus berhasil');
        $rowNoDesc = $pdo->query('SELECT description FROM tasks WHERE id = ' . (int) $noDesc['task_id'])->fetch();
        assertSame(null, $rowNoDesc['description'], 'Deskripsi kosong harus disimpan sebagai NULL');

        // Batas tepat 150 karakter diterima, 151 karakter dan kosong ditolak
        $exact150 = createTask($pdo, $userId, str_repeat('x', 150));
        assertTrue($exact150['success'] === true, 'Judul tepat 150 karakter harus diterima');

        $over150 = createTask($pdo, $userId, str_repeat('x', 151));
        assertTrue($over150['success'] === false, 'Judul > 150 karakter harus ditolak');

        $emptyTitle = createTask($pdo, $userId, '   ');
        assertTrue($emptyTitle['success'] === false, 'Judul kosong harus ditolak');

        $invalidUser = createTask($pdo, 0, 'Judul valid');
        assertTrue($invalidUser['success'] === false, 'User tidak valid harus ditolak');
    }, $stats);

    runTestCase('Read tasks mengisolasi data per user dan mengurutkan aktif dulu lalu terbaru', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userA = seedTestUser($pdo, $config, 'user_a');
        $userB = seedTestUser($pdo, $config, 'user_b');

        // Seed tugas untuk User A dengan waktu teratur agar urutan deterministik
        $insert = $pdo->prepare(
            'INSERT INTO tasks (user_id, title, description, is_completed, sort_order, completed_at, created_at, updated_at)
             VALUES (:user_id, :title, NULL, :is_completed, 0, :completed_at, :created_at, :updated_at)'
        );

        $insert->execute([
            ':user_id' => $userA,
            ':title' => 'A-1 Aktif Lama',
            ':is_completed' => 0,
            ':completed_at' => null,
            ':created_at' => '2026-12-17 09:00:00',
            ':updated_at' => '2026-12-17 09:00:00',
        ]);
        $insert->execute([
            ':user_id' => $userA,
            ':title' => 'A-2 Selesai Lama',
            ':is_completed' => 1,
            ':completed_at' => '2026-12-17 10:30:00',
            ':created_at' => '2026-12-17 10:00:00',
            ':updated_at' => '2026-12-17 10:30:00',
        ]);
        $insert->execute([
            ':user_id' => $userA,
            ':title' => 'A-3 Aktif Terbaru',
            ':is_completed' => 0,
            ':completed_at' => null,
            ':created_at' => '2026-12-17 11:00:00',
            ':updated_at' => '2026-12-17 11:00:00',
        ]);
        $insert->execute([
            ':user_id' => $userA,
            ':title' => 'A-4 Selesai Terbaru',
            ':is_completed' => 1,
            ':completed_at' => '2026-12-17 12:30:00',
            ':created_at' => '2026-12-17 12:00:00',
            ':updated_at' => '2026-12-17 12:30:00',
        ]);

        // Tugas milik User B tidak boleh muncul di daftar User A
        createTask($pdo, $userB, 'Tugas Rahasia User B');

        $tasksA = getTasksByUser($pdo, $userA);
        assertSame(4, count($tasksA), 'User A hanya boleh melihat 4 tugas miliknya');

        $titlesA = array_column($tasksA, 'title');
        assertSame(
            ['A-3 Aktif Terbaru', 'A-1 Aktif Lama', 'A-4 Selesai Terbaru', 'A-2 Selesai Lama'],
            $titlesA,
            'Urutan wajib: aktif terbaru -> aktif lama -> selesai terbaru -> selesai lama'
        );

        $tasksB = getTasksByUser($pdo, $userB);
        assertSame(1, count($tasksB), 'User B hanya boleh melihat 1 tugas miliknya');
        assertSame('Tugas Rahasia User B', $tasksB[0]['title'], 'Isi tugas User B harus sesuai');
    }, $stats);

    runTestCase('Toggle task status memperbarui is_completed dan completed_at secara konsisten', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userId = seedTestUser($pdo, $config, 'toggler');

        $created = createTask($pdo, $userId, 'Tugas Toggle');
        $taskId = (int) $created['task_id'];

        // Aktif -> Selesai
        $toDone = toggleTaskStatus($pdo, $userId, $taskId);
        assertTrue($toDone['success'] === true, 'Toggle ke selesai harus berhasil');
        assertSame(1, $toDone['is_completed'], 'Status baru harus 1');

        $rowDone = $pdo->query("SELECT is_completed, completed_at FROM tasks WHERE id = {$taskId}")->fetch();
        assertSame(1, (int) $rowDone['is_completed'], 'DB is_completed harus 1');
        assertTrue($rowDone['completed_at'] !== null && $rowDone['completed_at'] !== '', 'completed_at wajib terisi saat selesai');

        // Selesai -> Aktif kembali
        $toActive = toggleTaskStatus($pdo, $userId, $taskId);
        assertTrue($toActive['success'] === true, 'Toggle kembali ke aktif harus berhasil');
        assertSame(0, $toActive['is_completed'], 'Status baru harus 0');

        $rowActive = $pdo->query("SELECT is_completed, completed_at FROM tasks WHERE id = {$taskId}")->fetch();
        assertSame(0, (int) $rowActive['is_completed'], 'DB is_completed harus 0');
        assertSame(null, $rowActive['completed_at'], 'completed_at wajib NULL saat diaktifkan kembali');
    }, $stats);

    runTestCase('Delete task menghapus tugas milik sendiri dan menolak ID tidak valid', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userId = seedTestUser($pdo, $config, 'deleter');

        $created = createTask($pdo, $userId, 'Tugas Akan Dihapus');
        $taskId = (int) $created['task_id'];

        $deleted = deleteTask($pdo, $userId, $taskId);
        assertTrue($deleted['success'] === true, 'Penghapusan tugas milik sendiri harus berhasil');

        $remaining = getTasksByUser($pdo, $userId);
        assertSame(0, count($remaining), 'Tugas yang dihapus tidak boleh lagi ada di DB');

        $notFound = deleteTask($pdo, $userId, $taskId);
        assertTrue($notFound['success'] === false, 'Penghapusan ulang atau ID tidak ada harus ditolak');
    }, $stats);

    runTestCase('IDOR check: pengguna tidak dapat toggle atau hapus tugas milik akun lain', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $ownerId = seedTestUser($pdo, $config, 'owner_a');
        $attackerId = seedTestUser($pdo, $config, 'attacker_b');

        $created = createTask($pdo, $ownerId, 'Tugas Privat Owner');
        $ownersTaskId = (int) $created['task_id'];

        // Percobaan toggle oleh akun lain
        $toggleAttempt = toggleTaskStatus($pdo, $attackerId, $ownersTaskId);
        assertTrue($toggleAttempt['success'] === false, 'Toggle tugas milik akun lain wajib ditolak');

        // Percobaan delete oleh akun lain
        $deleteAttempt = deleteTask($pdo, $attackerId, $ownersTaskId);
        assertTrue($deleteAttempt['success'] === false, 'Delete tugas milik akun lain wajib ditolak');

        // Pastikan data milik owner tetap utuh dan masih aktif
        $row = $pdo->query("SELECT user_id, title, is_completed, completed_at FROM tasks WHERE id = {$ownersTaskId}")->fetch();
        assertTrue(is_array($row), 'Tugas pemilik tidak boleh terhapus oleh akun lain');
        assertSame($ownerId, (int) $row['user_id'], 'Pemilik tugas tidak boleh berubah');
        assertSame(0, (int) $row['is_completed'], 'Status tugas pemilik tidak boleh berubah');
        assertSame(null, $row['completed_at'], 'completed_at tugas pemilik tidak boleh berubah');
    }, $stats);
}
