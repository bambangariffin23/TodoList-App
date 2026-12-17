<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function runDeadlineIntegrationTests(array &$stats): void
{
    runTestCase('Tugas dapat dibuat tanpa deadline (NULL) atau dengan deadline valid', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userId = seedTestUser($pdo, $config, 'dl_user');

        $noDue = createTask($pdo, $userId, 'Tanpa Deadline', null, null, '');
        assertTrue($noDue['success'] === true, 'Tugas tanpa deadline harus berhasil');

        $withDue = createTask($pdo, $userId, 'Dengan Deadline', null, null, '2026-12-20T14:30', 'Asia/Jakarta');
        assertTrue($withDue['success'] === true, 'Tugas dengan deadline valid harus berhasil');

        $invalidDue = createTask($pdo, $userId, 'Deadline Rusak', null, null, '2026-02-31T99:99', 'Asia/Jakarta');
        assertTrue($invalidDue['success'] === false, 'Format deadline tidak valid wajib ditolak');

        $tasks = getTasksByUser($pdo, $userId);
        $byTitle = array_column($tasks, 'due_at', 'title');
        assertSame(null, $byTitle['Tanpa Deadline'], 'due_at kosong wajib tersimpan NULL');
        assertSame('2026-12-20 14:30:00', $byTitle['Dengan Deadline'], 'due_at wajib tersimpan format DATETIME');
    }, $stats);

    runTestCase('Pengaturan zona waktu pengguna mengonversi deadline secara konsisten ke penyimpanan Asia/Jakarta', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userId = seedTestUser($pdo, $config, 'tz_user');

        assertSame('Asia/Jakarta', getUserTimezone($pdo, $userId), 'Default timezone harus Asia/Jakarta');

        $badTz = updateUserTimezone($pdo, $userId, 'Mars/Olympus');
        assertTrue($badTz['success'] === false, 'Timezone tidak valid harus ditolak');

        $okTz = updateUserTimezone($pdo, $userId, 'Asia/Jayapura'); // UTC+9 (+2 jam dari Jakarta UTC+7)
        assertTrue($okTz['success'] === true, 'Update timezone Asia/Jayapura harus berhasil');
        assertSame('Asia/Jayapura', getUserTimezone($pdo, $userId), 'Timezone tersimpan harus Asia/Jayapura');

        // Input jam 15:00 WIT (UTC+9) -> disimpan sebagai 13:00 WIB (Asia/Jakarta, UTC+7)
        $res = createTask($pdo, $userId, 'Tugas WIT', null, null, '2026-12-20T15:00', 'Asia/Jayapura');
        assertTrue($res['success'] === true, 'Buat tugas dari timezone pengguna harus berhasil');

        $tasks = getTasksByUser($pdo, $userId);
        assertSame('2026-12-20 13:00:00', $tasks[0]['due_at'], 'Penyimpanan harus dikonversi konsisten ke Asia/Jakarta');
        assertSame('20 Dec 2026 15:00', formatDateTimeForUser($tasks[0]['due_at'], 'Asia/Jayapura'), 'Tampilan harus kembali ke zona waktu pengguna');
    }, $stats);
}
