<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
$username = currentUsername() ?? '';
$flash = consumeFlash();
$notice = null;
$oldCategoryName = consumeOldInput('category_name');

$categories = [];
try {
    $pdo = getPdoConnection($config);
    $categories = getCategoriesByUser($pdo, $userId);
} catch (Throwable $e) {
    error_log('Categories page load failure: ' . $e->getMessage());
    if ($flash === null) {
        $notice = [
            'type' => 'error',
            'message' => 'Gagal memuat daftar kategori.',
        ];
    }
}

$appName = (string) $config['app']['name'];
$pageTitle = 'Kategori';
$viewsDir = dirname(__DIR__, 2) . '/src/views/partials';

require $viewsDir . '/layout_head.php';
require $viewsDir . '/navbar.php';
?>
<main id="main-content" class="dashboard-main">
    <?php require $viewsDir . '/flash.php'; ?>

    <section class="card section-card" aria-labelledby="heading-create-category">
        <div class="section-head">
            <h1 id="heading-create-category">Kelola Kategori</h1>
            <p class="section-desc">Kelompokkan tugas Anda. Menghapus kategori tidak akan menghapus tugas.</p>
        </div>

        <form action="<?= e(appPath('/actions/category_create.php')) ?>" method="POST" class="inline-create-form" data-submit-guard novalidate>
            <?= csrfField() ?>
            <div class="form-group">
                <label for="category_name">Nama Kategori Baru</label>
                <div class="inline-input-row">
                    <input
                        type="text"
                        id="category_name"
                        name="name"
                        value="<?= e($oldCategoryName) ?>"
                        maxlength="80"
                        required
                        placeholder="Contoh: Pekerjaan, Kuliah, Pribadi"
                    >
                    <button type="submit" class="btn btn-primary">Tambah</button>
                </div>
            </div>
        </form>
    </section>

    <section class="card section-card" aria-labelledby="heading-category-list">
        <div class="section-head">
            <h2 id="heading-category-list">Daftar Kategori (<?= e(count($categories)) ?>)</h2>
        </div>

        <?php if ($categories === []): ?>
            <div class="empty-state" role="status">
                <p class="empty-title">Belum ada kategori</p>
                <p class="empty-desc">Tambahkan kategori di atas atau buat tugas tanpa kategori.</p>
            </div>
        <?php else: ?>
            <ul class="category-list">
                <?php foreach ($categories as $category): ?>
                    <li class="category-item">
                        <form action="<?= e(appPath('/actions/category_rename.php')) ?>" method="POST" class="category-rename-form" data-submit-guard>
                            <?= csrfField() ?>
                            <input type="hidden" name="category_id" value="<?= e((int) $category['id']) ?>">
                            <label for="cat-<?= e((int) $category['id']) ?>" class="sr-only">Nama kategori</label>
                            <input
                                type="text"
                                id="cat-<?= e((int) $category['id']) ?>"
                                name="name"
                                value="<?= e((string) $category['name']) ?>"
                                maxlength="80"
                                required
                            >
                            <button type="submit" class="btn btn-outline btn-sm">Simpan</button>
                        </form>

                        <form
                            action="<?= e(appPath('/actions/category_delete.php')) ?>"
                            method="POST"
                            data-delete-form
                            data-task-title="kategori <?= e((string) $category['name']) ?>"
                        >
                            <?= csrfField() ?>
                            <input type="hidden" name="category_id" value="<?= e((int) $category['id']) ?>">
                            <button
                                type="submit"
                                class="btn btn-danger btn-sm"
                                aria-label="Hapus kategori: <?= e((string) $category['name']) ?>"
                            >Hapus</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>

<dialog id="delete-confirm-dialog" class="confirm-dialog" aria-labelledby="dialog-delete-title" aria-describedby="dialog-delete-desc">
    <div class="confirm-dialog-box">
        <h3 id="dialog-delete-title">Konfirmasi Penghapusan</h3>
        <p id="dialog-delete-desc">
            Anda yakin ingin menghapus <strong data-dialog-task-name></strong>?
        </p>
        <div class="confirm-dialog-actions">
            <button type="button" class="btn btn-outline btn-sm" data-dialog-cancel>Batal</button>
            <button type="button" class="btn btn-danger btn-sm" data-dialog-confirm>Ya, Hapus</button>
        </div>
    </div>
</dialog>
<?php require $viewsDir . '/layout_foot.php'; ?>
