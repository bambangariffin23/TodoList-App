<?php

declare(strict_types=1);

/**
 * Partial navigasi atas sederhana untuk halaman privat (Dashboard).
 *
 * Variabel yang diharapkan:
 * - string $appName
 * - string $username
 */
?>
<header class="topbar">
    <div class="topbar-inner">
        <a href="<?= e(appPath('/pages/dashboard.php')) ?>" class="brand">
            <span class="brand-mark" aria-hidden="true">✓</span>
            <span class="brand-text"><?= e($appName) ?></span>
        </a>

        <nav class="topbar-nav" aria-label="Navigasi dashboard">
            <a href="<?= e(appPath('/pages/dashboard.php')) ?>" class="nav-link">Dashboard</a>
            <a href="<?= e(appPath('/pages/categories.php')) ?>" class="nav-link">Kategori</a>
            <a href="<?= e(appPath('/pages/settings.php')) ?>" class="nav-link">Pengaturan</a>
        </nav>

        <div class="topbar-user">
            <span class="user-badge" aria-label="Akun aktif">
                <span class="user-dot" aria-hidden="true"></span>
                <span><?= e($username) ?></span>
            </span>
            <form action="<?= e(appPath('/actions/logout.php')) ?>" method="POST" class="inline-form">
                <?= csrfField() ?>
                <button type="submit" class="btn btn-outline btn-sm">Logout</button>
            </form>
        </div>
    </div>
</header>
