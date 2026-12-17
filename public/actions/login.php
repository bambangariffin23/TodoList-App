<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();

requireGuest('/pages/dashboard.php');
requirePostWithCsrf('/pages/login.php');

$username = (string) ($_POST['username'] ?? '');
$password = (string) ($_POST['password'] ?? '');

setOldInput(['username' => trim($username)]);

try {
    $pdo = getPdoConnection($config);
    $result = loginUser($pdo, $username, $password);

    if ($result['success']) {
        consumeOldInput('username');
        redirectTo('/pages/dashboard.php');
    }

    setFlash('error', $result['message']);
    redirectTo('/pages/login.php');
} catch (Throwable $e) {
    error_log('Login action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat memproses login. Silakan coba lagi.');
    redirectTo('/pages/login.php');
}
