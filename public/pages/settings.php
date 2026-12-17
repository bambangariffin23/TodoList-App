<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
$username = currentUsername() ?? '';
$flash = consumeFlash();
$notice = null;

$settings = [
    'timezone' => 'Asia/Jakarta',
    'telegram_chat_id' => null,
    'telegram_enabled' => 0,
    'reminder_enabled' => 1,
];
$logs = [];

try {
    $pdo = getPdoConnection($config);
    $settings = getUserSettings($pdo, $userId);
    $logs = getNotificationLogsByUser($pdo, $userId, 20);
} catch (Throwable $e) {
    error_log('Settings page load failure: ' . $e->getMessage());
    if ($flash === null) {
        $notice = [
            'type' => 'error',
            'message' => 'Gagal memuat pengaturan pengguna.',
        ];
    }
}

$userTimezone = (string) $settings['timezone'];
$telegramChatId = (string) ($settings['telegram_chat_id'] ?? '');
$telegramEnabled = ((int) $settings['telegram_enabled']) === 1;
$botTokenConfigured = trim((string) ($config['telegram']['bot_token'] ?? '')) !== '';

$timezones = getCommonTimezones();
if (!array_key_exists($userTimezone, $timezones)) {
    $timezones[$userTimezone] = $userTimezone;
}

$appName = (string) $config['app']['name'];
$pageTitle = 'Pengaturan';
$viewsDir = dirname(__DIR__, 2) . '/src/views/partials';

require $viewsDir . '/layout_head.php';
require $viewsDir . '/navbar.php';
?>
<main id="main-content" class="dashboard-main">
    <?php require $viewsDir . '/flash.php'; ?>

    <section class="card section-card" aria-labelledby="heading-settings">
        <div class="section-head">
            <h1 id="heading-settings">Pengaturan &amp; Integrasi Telegram</h1>
            <p class="section-desc">Atur zona waktu serta pengingat notifikasi melalui Telegram Bot.</p>
        </div>

        <form action="<?= e(appPath('/actions/settings_update.php')) ?>" method="POST" data-submit-guard>
            <?= csrfField() ?>

            <div class="form-group">
                <label for="timezone">Zona Waktu</label>
                <select id="timezone" name="timezone" required>
                    <?php foreach ($timezones as $tzValue => $tzLabel): ?>
                        <option value="<?= e($tzValue) ?>" <?= $tzValue === $userTimezone ? 'selected' : '' ?>>
                            <?= e($tzLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="hint">Default aplikasi adalah Asia/Jakarta.</small>
            </div>

            <div class="form-group">
                <label for="telegram_chat_id">Telegram Chat ID <span class="optional-mark">(Opsional)</span></label>
                <input
                    type="text"
                    id="telegram_chat_id"
                    name="telegram_chat_id"
                    value="<?= e($telegramChatId) ?>"
                    maxlength="64"
                    placeholder="Contoh: 123456789"
                    aria-describedby="chat-id-hint"
                >
                <small id="chat-id-hint" class="hint">
                    Masukkan Chat ID numerik atau @username. Pastikan Anda sudah memulai percakapan dengan bot aplikasi.
                </small>
            </div>

            <div class="form-group checkbox-group">
                <label class="checkbox-label" for="telegram_enabled">
                    <input
                        type="checkbox"
                        id="telegram_enabled"
                        name="telegram_enabled"
                        value="1"
                        <?= $telegramEnabled ? 'checked' : '' ?>
                    >
                    <span>Aktifkan notifikasi Telegram</span>
                </label>
                <?php if (!$botTokenConfigured): ?>
                    <small class="hint">Catatan: Token bot Telegram pada konfigurasi server belum diisi.</small>
                <?php endif; ?>
            </div>

            <div class="form-actions form-actions--row">
                <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
            </div>
        </form>

        <?php if ($telegramEnabled && $telegramChatId !== ''): ?>
            <div class="telegram-test-box">
                <form action="<?= e(appPath('/actions/telegram_test.php')) ?>" method="POST" data-submit-guard>
                    <?= csrfField() ?>
                    <button type="submit" class="btn btn-outline btn-sm">Kirim Pesan Uji Telegram</button>
                </form>
            </div>
        <?php endif; ?>
    </section>

    <section class="card section-card" aria-labelledby="heading-notif-logs">
        <div class="section-head">
            <h2 id="heading-notif-logs">Riwayat Pengiriman Notifikasi</h2>
            <p class="section-desc">20 catatan pengiriman terbaru untuk akun Anda.</p>
        </div>

        <?php if ($logs === []): ?>
            <div class="empty-state" role="status">
                <p class="empty-title">Belum ada riwayat notifikasi</p>
                <p class="empty-desc">Catatan keberhasilan maupun kegagalan pengiriman akan muncul di sini.</p>
            </div>
        <?php else: ?>
            <ul class="notif-log-list">
                <?php foreach ($logs as $log): ?>
                    <?php $isSuccess = ($log['status'] ?? '') === 'SUCCESS'; ?>
                    <li class="notif-log-item">
                        <div class="task-meta-top">
                            <span class="task-badge <?= $isSuccess ? 'badge-active' : 'badge-overdue' ?>">
                                <?= e((string) $log['status']) ?>
                            </span>
                            <span class="task-badge badge-category"><?= e((string) $log['event_type']) ?></span>
                            <span class="task-time">
                                <?= e(formatDateTimeForUser((string) $log['created_at'], $userTimezone)) ?>
                            </span>
                        </div>
                        <?php if (!empty($log['message'])): ?>
                            <p class="task-desc"><?= nl2br(e((string) $log['message'])) ?></p>
                        <?php endif; ?>
                        <?php if (!$isSuccess && !empty($log['error_message'])): ?>
                            <p class="hint error-text">Alasan gagal: <?= e((string) $log['error_message']) ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>
<?php require $viewsDir . '/layout_foot.php'; ?>
