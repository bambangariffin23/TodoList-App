<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
requireGuest('/pages/dashboard.php');

$flash = consumeFlash();
$notice = null;
$oldUsername = consumeOldInput('username');
$registrationAllowed = isRegistrationAllowed($config);

$appName = (string) $config['app']['name'];
$pageTitle = 'Registrasi';
$viewsDir = dirname(__DIR__, 2) . '/src/views/partials';

require $viewsDir . '/layout_head.php';
?>
<main id="main-content" class="auth-main">
    <section class="card auth-card" aria-labelledby="heading-register">
        <div class="auth-brand">
            <span class="brand-mark" aria-hidden="true">✓</span>
            <span><?= e($appName) ?></span>
        </div>

        <h1 id="heading-register">Buat Akun Baru</h1>
        <p class="subtitle">Mulai ruang tugas pribadi Anda.</p>

        <?php require $viewsDir . '/flash.php'; ?>

        <?php if (!$registrationAllowed): ?>
            <div class="alert alert-error" role="alert">
                <div class="alert-content">
                    <span class="alert-icon" aria-hidden="true">!</span>
                    <span>Registrasi akun baru saat ini dinonaktifkan oleh pengelola aplikasi.</span>
                </div>
            </div>
            <p class="auth-footer">
                <a href="<?= e(appPath('/pages/login.php')) ?>">Kembali ke halaman login</a>
            </p>
        <?php else: ?>
            <form action="<?= e(appPath('/actions/register.php')) ?>" method="POST" data-submit-guard novalidate>
                <?= csrfField() ?>

                <div class="form-group">
                    <label for="username">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        value="<?= e($oldUsername) ?>"
                        minlength="3"
                        maxlength="50"
                        autocomplete="username"
                        aria-describedby="reg-username-hint"
                        required
                    >
                    <small id="reg-username-hint" class="hint">
                        3–50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).
                    </small>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            aria-describedby="reg-password-hint"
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
                    <small id="reg-password-hint" class="hint">Minimal 8 karakter.</small>
                </div>

                <div class="form-group">
                    <label for="password_confirm">Konfirmasi Password</label>
                    <div class="password-field">
                        <input
                            type="password"
                            id="password_confirm"
                            name="password_confirm"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                        <button
                            type="button"
                            class="password-toggle"
                            data-toggle-password="password_confirm"
                            aria-pressed="false"
                            aria-label="Tampilkan atau sembunyikan konfirmasi password"
                        >Lihat</button>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary btn-full">Daftar Sekarang</button>
                </div>
            </form>

            <p class="auth-footer">
                Sudah punya akun?
                <a href="<?= e(appPath('/pages/login.php')) ?>">Login di sini</a>
            </p>
        <?php endif; ?>
    </section>
</main>
<?php require $viewsDir . '/layout_foot.php'; ?>
