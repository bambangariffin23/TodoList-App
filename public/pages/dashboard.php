<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
$username = currentUsername() ?? '';
$flash = consumeFlash();
$notice = null;
$oldTitle = consumeOldInput('title');
$oldDescription = consumeOldInput('description');

$tasks = [];
try {
    $pdo = getPdoConnection($config);
    $tasks = getTasksByUser($pdo, $userId);
} catch (Throwable $e) {
    error_log('Dashboard task load failure: ' . $e->getMessage());
    if ($flash === null) {
        $notice = [
            'type' => 'error',
            'message' => 'Gagal memuat daftar tugas. Silakan periksa koneksi database.',
        ];
    }
}

$appName = (string) $config['app']['name'];
$pageTitle = 'Dashboard';
$viewsDir = dirname(__DIR__, 2) . '/src/views/partials';

require $viewsDir . '/layout_head.php';
require $viewsDir . '/navbar.php';
?>
<main id="main-content" class="dashboard-main">
    <?php require $viewsDir . '/flash.php'; ?>
    <?php require $viewsDir . '/task_form.php'; ?>
    <?php require $viewsDir . '/task_list.php'; ?>
</main>
<?php require $viewsDir . '/layout_foot.php'; ?>
