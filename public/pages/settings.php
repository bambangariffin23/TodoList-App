<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
$username = currentUsername() ?? '';
$flash = consumeFlash();
$notice = null;

$userTimezone = 'Asia/Jakarta';
try {
    $pdo = getPdoConnection($config);
    $userTimezone = getUserTimezone($pdo, $userId);
} catch (Throwable $e) {
    error_log('Settings page load failure: ' . $e->getMessage());
    if ($flash === null) {
        $notice = [
            'type' => 'error',
            'message' => 'Gagal memuat pengaturan pengguna.',
        ];
    }
}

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
            <h1 id="heading-settings">Pengaturan Pengguna</h1>
            <p class="section-desc">Sesuaikan zona waktu untuk pencatatan dan pengingat deadline tugas.</p>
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

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
            </div>
        </form>
    </section>
</main>
<?php require $viewsDir . '/layout_foot.php'; ?>
