<?php

declare(strict_types=1);

/**
 * Partial komponen Daftar Tugas (MVP + Phase 2: Kategori, Deadline, Edit, Filter).
 *
 * Variabel yang diharapkan:
 * - array<int, array<string, mixed>> $tasks
 * - array{total: int, active: int, completed: int} $taskStats
 * - string $statusFilter ('all'|'active'|'completed')
 * - string $userTimezone
 */
$currentFilter = $statusFilter ?? 'all';
$statsData = $taskStats ?? ['total' => count($tasks), 'active' => 0, 'completed' => 0];
$tzName = $userTimezone ?? 'Asia/Jakarta';

$activeTasks = [];
$completedTasks = [];

foreach ($tasks as $task) {
    if ((int) ($task['is_completed'] ?? 0) === 1) {
        $completedTasks[] = $task;
    } else {
        $activeTasks[] = $task;
    }
}

$displayedCount = count($tasks);
$activeDisplayedCount = count($activeTasks);
$completedDisplayedCount = count($completedTasks);

$renderTaskItem = static function (array $task, bool $isCompleted, string $tzName, string $currentFilter): void {
    $deadlineStatus = classifyTaskDeadlineStatus($task, $tzName);
    $dueFormatted = !empty($task['due_at']) ? formatDateTimeForUser((string) $task['due_at'], $tzName) : '';
?>
    <li class="task-item <?= $isCompleted ? 'task-item--completed' : 'task-item--active' ?>">
        <div class="task-body">
            <div class="task-meta-top">
                <span class="task-badge <?= $isCompleted ? 'badge-done' : 'badge-active' ?>">
                    <?= $isCompleted ? 'Selesai' : 'Aktif' ?>
                </span>

                <?php if (!empty($task['category_name'])): ?>
                    <span class="task-badge badge-category"><?= e((string) $task['category_name']) ?></span>
                <?php endif; ?>

                <?php if ($deadlineStatus === 'overdue'): ?>
                    <span class="task-badge badge-overdue">Terlewat</span>
                <?php elseif ($deadlineStatus === 'due_today'): ?>
                    <span class="task-badge badge-today">Hari Ini</span>
                <?php endif; ?>

                <span class="task-time">
                    Dibuat: <?= e(formatDateTimeForUser((string) $task['created_at'], $tzName)) ?>
                    <?php if ($dueFormatted !== ''): ?>
                        &middot; Tenggat: <?= e($dueFormatted) ?>
                    <?php endif; ?>
                    <?php if ($isCompleted && !empty($task['completed_at'])): ?>
                        &middot; Selesai: <?= e(formatDateTimeForUser((string) $task['completed_at'], $tzName)) ?>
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
                <input type="hidden" name="status" value="<?= e($currentFilter) ?>">
                <button
                    type="submit"
                    class="btn <?= $isCompleted ? 'btn-outline' : 'btn-success' ?> btn-sm"
                    aria-label="<?= $isCompleted ? 'Aktifkan kembali' : 'Tandai selesai' ?>: <?= e((string) $task['title']) ?>"
                ><?= $isCompleted ? 'Aktifkan' : 'Selesai' ?></button>
            </form>

            <a
                href="<?= e(appPath('/pages/task_edit.php?id=' . (int) $task['id'])) ?>"
                class="btn btn-outline btn-sm"
                aria-label="Edit tugas: <?= e((string) $task['title']) ?>"
            >Edit</a>

            <form
                action="<?= e(appPath('/actions/task_delete.php')) ?>"
                method="POST"
                data-delete-form
                data-task-title="<?= e((string) $task['title']) ?>"
            >
                <?= csrfField() ?>
                <input type="hidden" name="task_id" value="<?= e((int) $task['id']) ?>">
                <input type="hidden" name="status" value="<?= e($currentFilter) ?>">
                <button
                    type="submit"
                    class="btn btn-danger btn-sm"
                    aria-label="Hapus tugas: <?= e((string) $task['title']) ?>"
                >Hapus</button>
            </form>
        </div>
    </li>
<?php
};
?>
<section id="daftar-tugas" class="card section-card" aria-labelledby="heading-task-list">
    <div class="section-head section-head--row">
        <div>
            <h2 id="heading-task-list">Daftar Tugas</h2>
            <p class="section-desc">Tugas aktif ditampilkan lebih dahulu sebelum tugas selesai.</p>
        </div>

        <nav class="filter-tabs" aria-label="Filter status tugas">
            <a
                href="<?= e(appPath('/pages/dashboard.php?status=all')) ?>"
                class="filter-tab <?= $currentFilter === 'all' ? 'is-active' : '' ?>"
                <?= $currentFilter === 'all' ? 'aria-current="page"' : '' ?>
            >Semua (<?= e($statsData['total']) ?>)</a>
            <a
                href="<?= e(appPath('/pages/dashboard.php?status=active')) ?>"
                class="filter-tab <?= $currentFilter === 'active' ? 'is-active' : '' ?>"
                <?= $currentFilter === 'active' ? 'aria-current="page"' : '' ?>
            >Aktif (<?= e($statsData['active']) ?>)</a>
            <a
                href="<?= e(appPath('/pages/dashboard.php?status=completed')) ?>"
                class="filter-tab <?= $currentFilter === 'completed' ? 'is-active' : '' ?>"
                <?= $currentFilter === 'completed' ? 'aria-current="page"' : '' ?>
            >Selesai (<?= e($statsData['completed']) ?>)</a>
        </nav>
    </div>

    <?php if ($displayedCount === 0): ?>
        <div class="empty-state" role="status">
            <?php if ($statsData['total'] === 0): ?>
                <p class="empty-title">Belum ada tugas tercatat</p>
                <p class="empty-desc">Gunakan formulir di atas untuk menambahkan tugas pertama Anda.</p>
            <?php else: ?>
                <p class="empty-title">Tidak ada tugas pada filter ini</p>
                <p class="empty-desc">Pilih filter lain untuk melihat daftar tugas Anda.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php if ($activeDisplayedCount > 0): ?>
            <div class="task-group">
                <h3 class="task-group-title">Tugas Aktif (<?= e($activeDisplayedCount) ?>)</h3>
                <ul class="task-list">
                    <?php foreach ($activeTasks as $task): ?>
                        <?php $renderTaskItem($task, false, $tzName, $currentFilter); ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($completedDisplayedCount > 0): ?>
            <div class="task-group">
                <h3 class="task-group-title task-group-title--done">Tugas Selesai (<?= e($completedDisplayedCount) ?>)</h3>
                <ul class="task-list">
                    <?php foreach ($completedTasks as $task): ?>
                        <?php $renderTaskItem($task, true, $tzName, $currentFilter); ?>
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
