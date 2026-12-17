<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function runDeadlineReminderIntegrationTests(array &$stats): void
{
    runTestCase('Banner pengingat memisahkan tugas aktif overdue dan jatuh tempo hari ini serta mengecualikan tugas selesai', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userA = seedTestUser($pdo, $config, 'rem_user_a');
        $userB = seedTestUser($pdo, $config, 'rem_user_b');

        $now = new DateTimeImmutable('2026-12-17 14:00:00', new DateTimeZone('Asia/Jakarta'));

        // 1. Tugas aktif sudah lewat deadline -> overdue
        createTask($pdo, $userA, 'Aktif Overdue', null, null, '2026-12-17T12:00', 'Asia/Jakarta');

        // 2. Tugas SELESAI meski sudah lewat deadline -> TIDAK BOLEH masuk overdue
        $doneOverdue = createTask($pdo, $userA, 'Selesai Lewat Deadline', null, null, '2026-12-16T09:00', 'Asia/Jakarta');
        toggleTaskStatus($pdo, $userA, (int) $doneOverdue['task_id']);

        // 3. Tugas aktif jatuh tempo hari ini (belum lewat jam) -> due_today
        createTask($pdo, $userA, 'Aktif Hari Ini', null, null, '2026-12-17T20:00', 'Asia/Jakarta');

        // 4. Tugas aktif besok -> tidak masuk keduanya
        createTask($pdo, $userA, 'Aktif Besok', null, null, '2026-12-18T10:00', 'Asia/Jakarta');

        // 5. Tugas tanpa deadline -> tidak masuk keduanya
        createTask($pdo, $userA, 'Aktif Tanpa Deadline', null, null, '');

        // 6. Tugas overdue milik User B -> tidak boleh bocor ke User A
        createTask($pdo, $userB, 'Overdue Milik B', null, null, '2026-12-17T08:00', 'Asia/Jakarta');

        $reminders = getInAppDeadlineReminders($pdo, $userA, 'Asia/Jakarta', $now);

        assertSame(1, count($reminders['overdue']), 'Hanya 1 tugas aktif overdue untuk User A');
        assertSame('Aktif Overdue', $reminders['overdue'][0]['title'], 'Judul overdue harus sesuai');

        assertSame(1, count($reminders['due_today']), 'Hanya 1 tugas jatuh tempo hari ini untuk User A');
        assertSame('Aktif Hari Ini', $reminders['due_today'][0]['title'], 'Judul due_today harus sesuai');

        // Pastikan classifyTaskDeadlineStatus selalu null untuk tugas selesai
        assertSame(
            null,
            classifyTaskDeadlineStatus(['is_completed' => 1, 'due_at' => '2026-12-16 09:00:00'], 'Asia/Jakarta', $now),
            'Tugas selesai tidak boleh pernah berstatus overdue'
        );
    }, $stats);

    runTestCase('Klasifikasi deadline mengikuti zona waktu pengguna pada batas pergantian hari', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userId = seedTestUser($pdo, $config, 'rem_tz');

        // User memilih Asia/Jayapura (UTC+9, +2 jam lebih cepat dari Jakarta UTC+7)
        updateUserTimezone($pdo, $userId, 'Asia/Jayapura');

        // Waktu sekarang: 2026-12-17 22:30 WIB = 2026-12-18 00:30 WIT
        $now = new DateTimeImmutable('2026-12-17 22:30:00', new DateTimeZone('Asia/Jakarta'));

        // Tugas deadline 2026-12-18 09:00 WIT (disimpan 2026-12-18 07:00 WIB)
        // Menurut kalender Jakarta ini besok (18 Des), tetapi menurut kalender Jayapura saat ini SUDAH 18 Des -> due_today!
        createTask($pdo, $userId, 'Tugas Pagi WIT', null, null, '2026-12-18T09:00', 'Asia/Jayapura');

        $reminders = getInAppDeadlineReminders($pdo, $userId, 'Asia/Jayapura', $now);
        assertSame(1, count($reminders['due_today']), 'Deadline harus mengikuti tanggal zona waktu pengguna');
        assertSame('18 Dec 2026 09:00', $reminders['due_today'][0]['due_display'], 'Tampilan waktu harus format zona waktu pengguna');
    }, $stats);
}
