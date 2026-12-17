<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
$username = currentUsername() ?? '';
$flash = consumeFlash();
$oldTitle = consumeOldInput('title');
$oldDescription = consumeOldInput('description');

$tasks = [];
$dbLoadError = null;

try {
    $pdo = getPdoConnection($config);
    $tasks = getTasksByUser($pdo, $userId);
} catch (Throwable $e) {
    error_log('Dashboard task load failure: ' . $e->getMessage());
    $dbLoadError = 'Gagal memuat daftar tugas. Silakan periksa koneksi database.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — <?= e($config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= e(appPath('/assets/css/app.css')) ?>">
</head>
<body>
    <main class="dashboard-container">
        <header class="dashboard-header card">
            <div>
                <h1><?= e($config['app']['name']) ?></h1>
                <p class="subtitle">Masuk sebagai <strong><?= e($username) ?></strong></p>
            </div>
            <form action="<?= e(appPath('/actions/logout.php')) ?>" method="POST">
                <?= csrfField() ?>
                <button type="submit" class="btn btn-secondary btn-inline">Logout</button>
            </form>
        </header>

        <?php if ($flash !== null): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <?php if ($dbLoadError !== null): ?>
            <div class="alert alert-error" role="alert">
                <?= e($dbLoadError) ?>
            </div>
        <?php endif; ?>

        <section class="card section-gap">
            <h2>Tambah Tugas</h2>
            <form action="<?= e(appPath('/actions/task_create.php')) ?>" method="POST" novalidate>
                <?= csrfField() ?>

                <div class="form-group">
                    <label for="title">Judul Tugas</label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        value="<?= e($oldTitle) ?>"
                        maxlength="150"
                        required
                        placeholder="Contoh: Selesaikan laporan mingguan"
                    >
                </div>

                <div class="form-group">
                    <label for="description">Deskripsi (Opsional)</label>
                    <textarea
                        id="description"
                        name="description"
                        rows="3"
                        placeholder="Catatan tambahan tugas..."
                    ><?= e($oldDescription) ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-inline">Tambah Tugas</button>
            </form>
        </section>

        <section class="card section-gap">
            <h2>Daftar Tugas (<?= e(count($tasks)) ?>)</h2>

            <?php if ($tasks === []): ?>
                <p class="subtitle">Belum ada tugas. Tambahkan tugas pertama Anda di atas.</p>
            <?php else: ?>
                <ul class="task-list">
                    <?php foreach ($tasks as $task): ?>
                        <?php $isCompleted = (int) $task['is_completed'] === 1; ?>
                        <li class="task-item <?= $isCompleted ? 'task-completed' : 'task-active' ?>">
                            <div class="task-body">
                                <span class="task-badge <?= $isCompleted ? 'badge-done' : 'badge-active' ?>">
                                    <?= $isCompleted ? 'Selesai' : 'Aktif' ?>
                                </span>
                                <h3 class="task-title"><?= e((string) $task['title']) ?></h3>
                                <?php if (!empty($task['description'])): ?>
                                    <p class="task-desc"><?= nl2br(e((string) $task['description'])) ?></p>
                                <?php endif; ?>
                                <p class="hint">
                                    Dibuat: <?= e((string) $task['created_at']) ?>
                                    <?php if ($isCompleted && !empty($task['completed_at'])): ?>
                                        · Selesai: <?= e((string) $task['completed_at']) ?>
                                    <?php endif; ?>
                                </p>
                            </div>

                            <div class="task-actions">
                                <form action="<?= e(appPath('/actions/task_toggle.php')) ?>" method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="task_id" value="<?= e((int) $task['id']) ?>">
                                    <button type="submit" class="btn btn-secondary btn-small">
                                        <?= $isCompleted ? 'Aktifkan' : 'Selesai' ?>
                                    </button>
                                </form>

                                <form
                                    action="<?= e(appPath('/actions/task_delete.php')) ?>"
                                    method="POST"
                                    onsubmit="return confirm('Yakin ingin menghapus tugas ini?');"
                                >
                                    <?= csrfField() ?>
                                    <input type="hidden" name="task_id" value="<?= e((int) $task['id']) ?>">
                                    <button type="submit" class="btn btn-danger btn-small">Hapus</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
