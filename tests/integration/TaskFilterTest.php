<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function runTaskFilterIntegrationTests(array &$stats): void
{
    runTestCase('Filter status Semua, Aktif, dan Selesai bekerja akurat dan terisolasi per akun', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userA = seedTestUser($pdo, $config, 'filter_a');
        $userB = seedTestUser($pdo, $config, 'filter_b');

        $t1 = createTask($pdo, $userA, 'A Aktif 1');
        $t2 = createTask($pdo, $userA, 'A Selesai 1');
        $t3 = createTask($pdo, $userA, 'A Aktif 2');
        toggleTaskStatus($pdo, $userA, (int) $t2['task_id']);

        $b1 = createTask($pdo, $userB, 'B Selesai');
        toggleTaskStatus($pdo, $userB, (int) $b1['task_id']);

        $statsA = getTaskStatsByUser($pdo, $userA);
        assertSame(3, $statsA['total'], 'Total User A harus 3');
        assertSame(2, $statsA['active'], 'Aktif User A harus 2');
        assertSame(1, $statsA['completed'], 'Selesai User A harus 1');

        $all = getTasksByUser($pdo, $userA, 'all');
        assertSame(3, count($all), 'Filter all harus mengembalikan 3 tugas User A');

        $active = getTasksByUser($pdo, $userA, 'active');
        assertSame(2, count($active), 'Filter active harus mengembalikan 2 tugas aktif User A');
        foreach ($active as $row) {
            assertSame(0, (int) $row['is_completed'], 'Semua item filter active harus berstatus aktif');
            assertSame($userA, (int) $row['user_id'], 'Hasil filter wajib milik User A');
        }

        $completed = getTasksByUser($pdo, $userA, 'completed');
        assertSame(1, count($completed), 'Filter completed harus mengembalikan 1 tugas selesai User A');
        assertSame('A Selesai 1', $completed[0]['title'], 'Judul tugas selesai harus sesuai');

        // Filter tidak dikenal fallback aman ke 'all'
        assertSame('all', normalizeStatusFilter('invalid_sql; DROP TABLE'), 'Filter tidak valid harus fallback ke all');
        $fallbackAll = getTasksByUser($pdo, $userA, 'invalid');
        assertSame(3, count($fallbackAll), 'Filter fallback harus mengembalikan semua tugas User A');
    }, $stats);
}
