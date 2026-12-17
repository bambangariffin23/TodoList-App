<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
$username = currentUsername() ?? '';
$flash = consumeFlash();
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
    <main class="auth-container">
        <section class="card">
            <h1>Dashboard Privat</h1>
            <p class="subtitle">
                Masuk sebagai <strong><?= e($username) ?></strong> (ID: <?= e($userId) ?>)
            </p>

            <?php if ($flash !== null): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <p class="hint">
                Sesi autentikasi aktif. Fitur manajemen tugas akan diimplementasikan pada tahap berikutnya.
            </p>

            <form action="<?= e(appPath('/actions/logout.php')) ?>" method="POST" class="logout-form">
                <?= csrfField() ?>
                <button type="submit" class="btn btn-secondary">Logout</button>
            </form>
        </section>
    </main>
</body>
</html>
