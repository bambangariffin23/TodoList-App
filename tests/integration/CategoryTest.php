<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function runCategoryIntegrationTests(array &$stats): void
{
    runTestCase('Kategori dapat dibuat, diubah namanya, dan menolak duplikat per user', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userA = seedTestUser($pdo, $config, 'cat_a');
        $userB = seedTestUser($pdo, $config, 'cat_b');

        $res1 = createCategory($pdo, $userA, '  Pekerjaan  ');
        assertTrue($res1['success'] === true, 'Buat kategori valid harus berhasil');
        $catId = (int) $res1['category_id'];

        $dup = createCategory($pdo, $userA, 'Pekerjaan');
        assertTrue($dup['success'] === false, 'Nama kategori duplikat per user wajib ditolak');

        // User berbeda boleh memakai nama kategori yang sama
        $otherUserSameName = createCategory($pdo, $userB, 'Pekerjaan');
        assertTrue($otherUserSameName['success'] === true, 'User lain boleh memakai nama kategori yang sama');

        $over80 = createCategory($pdo, $userA, str_repeat('k', 81));
        assertTrue($over80['success'] === false, 'Nama kategori > 80 karakter wajib ditolak');

        $renamed = renameCategory($pdo, $userA, $catId, 'Kantor');
        assertTrue($renamed['success'] === true, 'Rename kategori milik sendiri harus berhasil');

        $cats = getCategoriesByUser($pdo, $userA);
        assertSame(1, count($cats), 'User A hanya melihat kategorinya sendiri');
        assertSame('Kantor', $cats[0]['name'], 'Nama kategori harus berubah menjadi Kantor');
    }, $stats);

    runTestCase('Tugas dapat terhubung ke kategori pemilik dan menolak kategori milik akun lain (IDOR)', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userA = seedTestUser($pdo, $config, 'cat_owner');
        $userB = seedTestUser($pdo, $config, 'cat_other');

        $catB = createCategory($pdo, $userB, 'Pribadi B');
        $catBId = (int) $catB['category_id'];

        $catA = createCategory($pdo, $userA, 'Kuliah');
        $catAId = (int) $catA['category_id'];

        // User A mencoba memakai kategori milik User B -> wajib ditolak
        $idor = createTask($pdo, $userA, 'Tugas Curang', null, $catBId);
        assertTrue($idor['success'] === false, 'Pemakaian kategori milik akun lain wajib ditolak');

        // User A memakai kategorinya sendiri -> berhasil
        $ok = createTask($pdo, $userA, 'Tugas Kuliah', null, $catAId);
        assertTrue($ok['success'] === true, 'Pemakaian kategori milik sendiri harus berhasil');

        // Tugas tanpa kategori tetap diperbolehkan
        $noCat = createTask($pdo, $userA, 'Tugas Tanpa Kategori', null, null);
        assertTrue($noCat['success'] === true, 'Tugas tanpa kategori wajib tetap diperbolehkan');

        $tasks = getTasksByUser($pdo, $userA);
        assertSame(2, count($tasks), 'Harus ada 2 tugas milik User A');
        $byTitle = array_column($tasks, 'category_name', 'title');
        assertSame('Kuliah', $byTitle['Tugas Kuliah'], 'Nama kategori harus ikut dimuat lewat JOIN');
        assertSame(null, $byTitle['Tugas Tanpa Kategori'], 'Tugas tanpa kategori memiliki category_name NULL');
    }, $stats);

    runTestCase('Menghapus kategori mempertahankan tugas (category_id menjadi NULL) dan menolak hapus lintas akun', function (): void {
        $pdo = createTestPdo();
        $config = createTestConfig(true);
        $userA = seedTestUser($pdo, $config, 'cat_del_a');
        $userB = seedTestUser($pdo, $config, 'cat_del_b');

        $cat = createCategory($pdo, $userA, 'Belanja');
        $catId = (int) $cat['category_id'];
        createTask($pdo, $userA, 'Beli Susu', null, $catId);

        // User B tidak boleh menghapus atau rename kategori User A
        $idorDel = deleteCategory($pdo, $userB, $catId);
        assertTrue($idorDel['success'] === false, 'Hapus kategori milik akun lain wajib ditolak');
        $idorRename = renameCategory($pdo, $userB, $catId, 'Hack');
        assertTrue($idorRename['success'] === false, 'Rename kategori milik akun lain wajib ditolak');

        // User A menghapus kategorinya sendiri -> tugas tetap ada dengan category_id NULL
        $del = deleteCategory($pdo, $userA, $catId);
        assertTrue($del['success'] === true, 'Hapus kategori milik sendiri harus berhasil');

        $tasks = getTasksByUser($pdo, $userA);
        assertSame(1, count($tasks), 'Tugas tidak boleh terhapus saat kategori dihapus');
        assertSame(null, $tasks[0]['category_id'], 'category_id tugas wajib menjadi NULL');
    }, $stats);
}
