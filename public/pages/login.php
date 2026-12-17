<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
requireGuest('/pages/dashboard.php');

$flash = consumeFlash();
$notice = (isset($_GET['logged_out']) && $_GET['logged_out'] === '1')
    ? ['type' => 'success', 'message' => 'Anda telah berhasil logout.']
    : null;
$oldUsername = consumeOldInput('username');
$registrationAllowed = isRegistrationAllowed($config);

$appName = (string) $config['app']['name'];
$pageTitle = 'Login';
$viewsDir = dirname(__DIR__, 2) . '/src/views/partials';

require $viewsDir . '/layout_head.php';
?>
<main id="main-content" class="auth-main">
    <section class="card auth-card" aria-labelledby="heading-login">
        <div class="auth-brand">
            <span class="brand-mark" aria-hidden="true">✓</span>
            <span><?= e($appName) ?></span>
        </div>

        <h1 id="heading-login">Masuk ke Akun</h1>
        <p class="subtitle">Kelola tugas harian Anda dengan rapi dan aman.</p>

        <?php require $viewsDir . '/flash.php'; ?>

        <form action="<?= e(appPath('/actions/login.php')) ?>" method="POST" data-submit-guard novalidate>
            <?= csrfField() ?>

            <div class="form-group">
                <label for="username">Username</label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    value="<?= e($oldUsername) ?>"
                    maxlength="50"
                    autocomplete="username"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="password-field">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="current-password"
                        required
                    >
                    <button
                        type="button"
                        class="password-toggle"
                        data-toggle-password="password"
                        aria-pressed="false"
                        aria-label="Tampilkan atau sembunyikan password"
                    >Lihat</button>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-full">Masuk</button>
            </div>
        </form>

        <?php if ($registrationAllowed): ?>
            <p class="auth-footer">
                Belum punya akun?
                <a href="<?= e(appPath('/pages/register.php')) ?>">Daftar di sini</a>
            </p>
        <?php endif; ?>
    </section>
</main>
<?php require $viewsDir . '/layout_foot.php'; ?>
