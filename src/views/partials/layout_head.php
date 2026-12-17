<?php

declare(strict_types=1);

/**
 * Partial pembuka dokumen HTML5 dengan aksesibilitas dasar dan pemisahan CSS/JS.
 *
 * Variabel yang diharapkan:
 * - string $pageTitle
 * - string $appName
 * - string $bodyClass (opsional)
 */
$resolvedBodyClass = isset($bodyClass) ? trim((string) $bodyClass) : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e($appName) ?></title>
    <link rel="stylesheet" href="<?= e(appPath('/assets/css/app.css')) ?>">
    <script src="<?= e(appPath('/assets/js/app.js')) ?>" defer></script>
</head>
<body<?= $resolvedBodyClass !== '' ? ' class="' . e($resolvedBodyClass) . '"' : '' ?>>
    <a href="#main-content" class="skip-link">Langsung ke konten utama</a>
