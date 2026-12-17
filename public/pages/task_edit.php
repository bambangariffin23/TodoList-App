<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
$username = currentUsername() ?? '';
$flash = consumeFlash();
$notice = null;

$rawId = $_GET['id'] ?? '';
$taskId = (is_scalar($rawId) && ctype_digit((string) $rawId)) ? (int) $rawId : 0;
if ($taskId <= 0) {
    setFlash('error', 'Tugas tidak ditemukan.');
    redirectTo('/pages/dashboard.php');
}

$task = null;
$categories = [];
$userTimezone = 'Asia/Jakarta';

try {
    $pdo = getPdoConnection($config);
    $task = getTaskByIdForUser($pdo, $userId, $taskId);
    if ($task === null) {
        setFlash('error', 'Tugas tidak ditemukan atau tidak dapat diakses.');
        redirectTo('/pages/dashboard.php');
    }
    $categories = getCategoriesByUser($pdo, $userId);
    $userTimezone = getUserTimezone($pdo, $userId);
} catch (Throwable $e) {
    error_log('Task edit page load failure: ' . $e->getMessage());
    setFlash('error', 'Gagal memuat detail tugas.');
    redirectTo('/pages/dashboard.php');
}

$dueLocalValue = formatDateTimeLocalInput(
    isset($task['due_at']) ? (string) $task['due_at'] : null,
    $userTimezone
);

$appName = (string) $config['app']['name'];
$pageTitle = 'Edit Tugas';
$viewsDir = dirname(__DIR__, 2) . '/src/views/partials';

require $viewsDir . '/layout_head.php';
require $viewsDir . '/navbar.php';
?>
<main id="main-content" class="dashboard-main">
    <?php require $viewsDir . '/flash.php'; ?>

    <section class="card section-card" aria-labelledby="heading-edit-task">
        <div class="section-head section-head--row">
            <div>
                <h1 id="heading-edit-task">Edit Tugas</h1>
                <p class="section-desc">Perbarui judul, deskripsi, kategori, atau deadline tugas Anda.</p>
            </div>
            <a href="<?= e(appPath('/pages/dashboard.php')) ?>" class="btn btn-outline btn-sm">Kembali ke Dashboard</a>
        </div>

        <form action="<?= e(appPath('/actions/task_update.php')) ?>" method="POST" class="task-form" data-submit-guard novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="task_id" value="<?= e((int) $task['id']) ?>">

            <div class="form-group">
                <div class="label-row">
                    <label for="title">Judul Tugas <span class="required-mark" aria-hidden="true">*</span></label>
                    <span id="edit-title-counter" class="char-counter" aria-live="polite">0 / 150</span>
                </div>
                <input
                    type="text"
                    id="title"
                    name="title"
                    value="<?= e((string) $task['title']) ?>"
                    maxlength="150"
                    required
                    data-char-count="150"
                    data-char-target="edit-title-counter"
                >
            </div>

            <div class="form-row-2">
                <div class="form-group">
                    <label for="category_id">Kategori <span class="optional-mark">(Opsional)</span></label>
                    <select id="category_id" name="category_id">
                        <option value="">Tanpa kategori</option>
                        <?php foreach ($categories as $cat): ?>
                            <option
                                value="<?= e((int) $cat['id']) ?>"
                                <?= ((int) ($task['category_id'] ?? 0) === (int) $cat['id']) ? 'selected' : '' ?>
                            >
                                <?= e((string) $cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="due_at">Deadline <span class="optional-mark">(Opsional)</span></label>
                    <input
                        type="datetime-local"
                        id="due_at"
                        name="due_at"
                        value="<?= e($dueLocalValue) ?>"
                        aria-describedby="edit-due-hint"
                    >
                    <small id="edit-due-hint" class="hint">Zona waktu: <?= e($userTimezone) ?>. Kosongkan untuk menghapus deadline.</small>
                </div>
            </div>

            <div class="form-group">
                <label for="description">Deskripsi <span class="optional-mark">(Opsional)</span></label>
                <textarea id="description" name="description" rows="4"><?= e((string) ($task['description'] ?? '')) ?></textarea>
            </div>

            <div class="form-actions form-actions--row">
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                <a href="<?= e(appPath('/pages/dashboard.php')) ?>" class="btn btn-outline">Batal</a>
            </div>
        </form>
    </section>
</main>
<?php require $viewsDir . '/layout_foot.php'; ?>
