<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
requireGuest('/pages/dashboard.php');

$flash = consumeFlash();
$oldUsername = consumeOldInput('username');
$registrationAllowed = isRegistrationAllowed($config);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi — <?= e($config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= e(appPath('/assets/css/app.css')) ?>">
</head>
<body>
    <main class="auth-container">
        <section class="card">
            <h1>Buat Akun</h1>
            <p class="subtitle"><?= e($config['app']['name']) ?></p>

            <?php if ($flash !== null): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <?php if (!$registrationAllowed): ?>
                <div class="alert alert-error" role="alert">
                    Registrasi akun baru saat ini dinonaktifkan oleh pengelola aplikasi.
                </div>
                <p class="auth-footer">
                    <a href="<?= e(appPath('/pages/login.php')) ?>">Kembali ke halaman login</a>
                </p>
            <?php else: ?>
                <form action="<?= e(appPath('/actions/register.php')) ?>" method="POST" novalidate>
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
                            required
                        >
                        <small class="hint">3–50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).</small>
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                        <small class="hint">Minimal 8 karakter.</small>
                    </div>

                    <div class="form-group">
                        <label for="password_confirm">Konfirmasi Password</label>
                        <input
                            type="password"
                            id="password_confirm"
                            name="password_confirm"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary">Daftar</button>
                </form>

                <p class="auth-footer">
                    Sudah punya akun?
                    <a href="<?= e(appPath('/pages/login.php')) ?>">Login di sini</a>
                </p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
