<?php

declare(strict_types=1);

/**
 * Partial banner pengingat deadline dalam aplikasi (diperiksa saat halaman dibuka).
 *
 * Variabel yang diharapkan:
 * - array{overdue: array<int, array<string, mixed>>, due_today: array<int, array<string, mixed>>} $reminders
 */
$overdueItems = $reminders['overdue'] ?? [];
$dueTodayItems = $reminders['due_today'] ?? [];
$overdueCount = count($overdueItems);
$dueTodayCount = count($dueTodayItems);

if ($overdueCount > 0 || $dueTodayCount > 0):
?>
<section class="reminder-stack" aria-label="Pengingat deadline">
    <?php if ($overdueCount > 0): ?>
        <div class="reminder-banner reminder-banner--overdue" role="alert">
            <div class="reminder-head">
                <strong><?= e($overdueCount) ?> tugas melewati deadline</strong>
            </div>
            <ul class="reminder-list">
                <?php foreach (array_slice($overdueItems, 0, 5) as $item): ?>
                    <li>
                        <span><?= e((string) $item['title']) ?></span>
                        <span class="reminder-time">(<?= e((string) $item['due_display']) ?>)</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($dueTodayCount > 0): ?>
        <div class="reminder-banner reminder-banner--today" role="status">
            <div class="reminder-head">
                <strong><?= e($dueTodayCount) ?> tugas jatuh tempo hari ini</strong>
            </div>
            <ul class="reminder-list">
                <?php foreach (array_slice($dueTodayItems, 0, 5) as $item): ?>
                    <li>
                        <span><?= e((string) $item['title']) ?></span>
                        <span class="reminder-time">(<?= e((string) $item['due_display']) ?>)</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
