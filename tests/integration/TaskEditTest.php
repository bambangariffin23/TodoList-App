<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function runTaskEditIntegrationTests(array &$stats): void
{
    runTestCase('Edit tugas memperbarui judul, deskripsi, kategori, deadline, serta mengosongkan opsional', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userId = seedTestUser($pdo, $config, 'editor');

        $cat1 = createCategory($pdo, $userId, 'Kerja');
        $cat2 = createCategory($pdo, $userId, 'Rumah');
        $created = createTask($pdo, $userId, 'Judul Awal', 'Desc Awal', (int) $cat1['category_id'], '2026-12-20T09:00', 'Asia/Jakarta');
        $taskId = (int) $created['task_id'];

        $updated = updateTask(
            $pdo,
            $userId,
            $taskId,
            'Judul Baru',
            'Desc Baru',
            (int) $cat2['category_id'],
            '2026-12-22T18:30',
            'Asia/Jakarta'
        );
        assertTrue($updated['success'] === true, 'Update tugas valid harus berhasil');

        $row = getTaskByIdForUser($pdo, $userId, $taskId);
        assertSame('Judul Baru', $row['title'], 'Judul harus terbarui');
        assertSame('Desc Baru', $row['description'], 'Deskripsi harus terbarui');
        assertSame((int) $cat2['category_id'], (int) $row['category_id'], 'Kategori harus berpindah');
        assertSame('2026-12-22 18:30:00', $row['due_at'], 'Deadline harus terbarui');

        // Kosongkan kategori dan deadline
        $cleared = updateTask($pdo, $userId, $taskId, 'Judul Final', '', null, '', 'Asia/Jakarta');
        assertTrue($cleared['success'] === true, 'Update mengosongkan opsional harus berhasil');
        $rowCleared = getTaskByIdForUser($pdo, $userId, $taskId);
        assertSame(null, $rowCleared['category_id'], 'Kategori harus bisa dikosongkan ke NULL');
        assertSame(null, $rowCleared['due_at'], 'Deadline harus bisa dikosongkan ke NULL');
        assertSame(null, $rowCleared['description'], 'Deskripsi harus bisa dikosongkan ke NULL');
    }, $stats);

    runTestCase('Edit tugas menolak tugas atau kategori milik akun lain (IDOR)', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $owner = seedTestUser($pdo, $config, 'edit_owner');
        $attacker = seedTestUser($pdo, $config, 'edit_attacker');

        $ownerTask = createTask($pdo, $owner, 'Tugas Milik Owner');
        $ownerTaskId = (int) $ownerTask['task_id'];

        $attackerCat = createCategory($pdo, $attacker, 'Cat Attacker');
        $attackerTask = createTask($pdo, $attacker, 'Tugas Attacker');

        // Attacker tidak boleh edit tugas Owner
        $idorTask = updateTask($pdo, $attacker, $ownerTaskId, 'Dibajak');
        assertTrue($idorTask['success'] === false, 'Edit tugas milik akun lain wajib ditolak');
        assertSame(null, getTaskByIdForUser($pdo, $attacker, $ownerTaskId), 'Detail tugas akun lain tidak boleh terbaca');

        // Owner tidak boleh menyematkan kategori milik Attacker ke tugas Owner
        $idorCat = updateTask($pdo, $owner, $ownerTaskId, 'Tugas Owner', null, (int) $attackerCat['category_id']);
        assertTrue($idorCat['success'] === false, 'Edit memakai kategori milik akun lain wajib ditolak');

        $row = getTaskByIdForUser($pdo, $owner, $ownerTaskId);
        assertSame('Tugas Milik Owner', $row['title'], 'Tugas pemilik tidak boleh berubah');
        assertSame(null, $row['category_id'], 'Kategori tugas pemilik tidak boleh berubah');
    }, $stats);
}
