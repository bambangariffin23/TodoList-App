<?php

declare(strict_types=1);

/**
 * Partial komponen Daftar Tugas MVP (tanpa data dummy, mendukung tugas aktif & selesai).
 *
 * Variabel yang diharapkan:
 * - array<int, array<string, mixed>> $tasks
 */
$activeTasks = [];
$completedTasks = [];

foreach ($tasks as $task) {
    if ((int) ($task['is_completed'] ?? 0) === 1) {
        $completedTasks[] = $task;
    } else {
        $activeTasks[] = $task;
    }
}

$totalCount = count($tasks);
$activeCount = count($activeTasks);
$completedCount = count($completedTasks);
?>
<section id="daftar-tugas" class="card section-card" aria-labelledby="heading-task-list">
    <div class="section-head section-head--row">
        <div>
            <h2 id="heading-task-list">Daftar Tugas</h2>
            <p class="section-desc">Tugas aktif ditampilkan lebih dahulu sebelum tugas selesai.</p>
        </div>
        <div class="stats-bar" aria-label="Ringkasan tugas">
            <span class="stat-pill">Total: <strong><?= e($totalCount) ?></strong></span>
            <span class="stat-pill stat-pill--active">Aktif: <strong><?= e($activeCount) ?></strong></span>
            <span class="stat-pill stat-pill--done">Selesai: <strong><?= e($completedCount) ?></strong></span>
        </div>
    </div>

    <?php if ($totalCount === 0): ?>
        <div class="empty-state" role="status">
            <p class="empty-title">Belum ada tugas tercatat</p>
            <p class="empty-desc">Gunakan formulir di atas untuk menambahkan tugas pertama Anda.</p>
        </div>
    <?php else: ?>
        <?php if ($activeCount > 0): ?>
            <div class="task-group">
                <h3 class="task-group-title">Tugas Aktif (<?= e($activeCount) ?>)</h3>
                <ul class="task-list">
                    <?php foreach ($activeTasks as $task): ?>
                        <li class="task-item task-item--active">
                            <div class="task-body">
                                <div class="task-meta-top">
                                    <span class="task-badge badge-active">Aktif</span>
                                    <span class="task-time">Dibuat: <?= e((string) $task['created_at']) ?></span>
                                </div>
                                <h4 class="task-title"><?= e((string) $task['title']) ?></h4>
                                <?php if (!empty($task['description'])): ?>
                                    <p class="task-desc"><?= nl2br(e((string) $task['description'])) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="task-actions">
                                <form action="<?= e(appPath('/actions/task_toggle.php')) ?>" method="POST" data-submit-guard>
                                    <?= csrfField() ?>
                                    <input type="hidden" name="task_id" value="<?= e((int) $task['id']) ?>">
                                    <button
                                        type="submit"
                                        class="btn btn-success btn-sm"
                                        aria-label="Tandai selesai: <?= e((string) $task['title']) ?>"
                                    >Selesai</button>
                                </form>

                                <form
                                    action="<?= e(appPath('/actions/task_delete.php')) ?>"
                                    method="POST"
                                    data-delete-form
                                    data-task-title="<?= e((string) $task['title']) ?>"
                                >
                                    <?= csrfField() ?>
                                    <input type="hidden" name="task_id" value="<?= e((int) $task['id']) ?>">
                                    <button
                                        type="submit"
                                        class="btn btn-danger btn-sm"
                                        aria-label="Hapus tugas: <?= e((string) $task['title']) ?>"
                                    >Hapus</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($completedCount > 0): ?>
            <div class="task-group">
                <h3 class="task-group-title task-group-title--done">Tugas Selesai (<?= e($completedCount) ?>)</h3>
                <ul class="task-list">
                    <?php foreach ($completedTasks as $task): ?>
                        <li class="task-item task-item--completed">
                            <div class="task-body">
                                <div class="task-meta-top">
                                    <span class="task-badge badge-done">Selesai</span>
                                    <span class="task-time">
                                        Dibuat: <?= e((string) $task['created_at']) ?>
                                        <?php if (!empty($task['completed_at'])): ?>
                                            &middot; Selesai: <?= e((string) $task['completed_at']) ?>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <h4 class="task-title"><?= e((string) $task['title']) ?></h4>
                                <?php if (!empty($task['description'])): ?>
                                    <p class="task-desc"><?= nl2br(e((string) $task['description'])) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="task-actions">
                                <form action="<?= e(appPath('/actions/task_toggle.php')) ?>" method="POST" data-submit-guard>
                                    <?= csrfField() ?>
                                    <input type="hidden" name="task_id" value="<?= e((int) $task['id']) ?>">
                                    <button
                                        type="submit"
                                        class="btn btn-outline btn-sm"
                                        aria-label="Aktifkan kembali: <?= e((string) $task['title']) ?>"
                                    >Aktifkan</button>
                                </form>

                                <form
                                    action="<?= e(appPath('/actions/task_delete.php')) ?>"
                                    method="POST"
                                    data-delete-form
                                    data-task-title="<?= e((string) $task['title']) ?>"
                                >
                                    <?= csrfField() ?>
                                    <input type="hidden" name="task_id" value="<?= e((int) $task['id']) ?>">
                                    <button
                                        type="submit"
                                        class="btn btn-danger btn-sm"
                                        aria-label="Hapus tugas: <?= e((string) $task['title']) ?>"
                                    >Hapus</button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<dialog id="delete-confirm-dialog" class="confirm-dialog" aria-labelledby="dialog-delete-title" aria-describedby="dialog-delete-desc">
    <div class="confirm-dialog-box">
        <h3 id="dialog-delete-title">Hapus Tugas?</h3>
        <p id="dialog-delete-desc">
            Tugas <strong data-dialog-task-name></strong> akan dihapus secara permanen.
        </p>
        <div class="confirm-dialog-actions">
            <button type="button" class="btn btn-outline btn-sm" data-dialog-cancel>Batal</button>
            <button type="button" class="btn btn-danger btn-sm" data-dialog-confirm>Ya, Hapus</button>
        </div>
    </div>
</dialog>
