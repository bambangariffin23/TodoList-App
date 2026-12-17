<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
requireGuest('/pages/dashboard.php');

$flash = consumeFlash();
$oldUsername = consumeOldInput('username');
$registrationAllowed = isRegistrationAllowed($config);
$loggedOutNotice = isset($_GET['logged_out']) && $_GET['logged_out'] === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= e($config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= e(appPath('/assets/css/app.css')) ?>">
</head>
<body>
    <main class="auth-container">
        <section class="card">
            <h1>Login</h1>
            <p class="subtitle"><?= e($config['app']['name']) ?></p>

            <?php if ($flash !== null): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <?= e($flash['message']) ?>
                </div>
            <?php elseif ($loggedOutNotice): ?>
                <div class="alert alert-success" role="status">
                    Anda telah berhasil logout.
                </div>
            <?php endif; ?>

            <form action="<?= e(appPath('/actions/login.php')) ?>" method="POST" novalidate>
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
                    <input
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary">Masuk</button>
            </form>

            <?php if ($registrationAllowed): ?>
                <p class="auth-footer">
                    Belum punya akun?
                    <a href="<?= e(appPath('/pages/register.php')) ?>">Daftar di sini</a>
                </p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
