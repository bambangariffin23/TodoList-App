<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();

requireGuest('/pages/dashboard.php');
requirePostWithCsrf('/pages/register.php');

if (!isRegistrationAllowed($config)) {
    setFlash('error', 'Registrasi pengguna baru saat ini dinonaktifkan.');
    redirectTo('/pages/login.php');
}

$username = (string) ($_POST['username'] ?? '');
$password = (string) ($_POST['password'] ?? '');
$passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

setOldInput(['username' => trim($username)]);

try {
    $pdo = getPdoConnection($config);
    $result = registerUser($pdo, $config, $username, $password, $passwordConfirm);

    if ($result['success']) {
        consumeOldInput('username');
        setFlash('success', $result['message']);
        redirectTo('/pages/login.php');
    }

    setFlash('error', $result['message']);
    redirectTo('/pages/register.php');
} catch (Throwable $e) {
    error_log('Register action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat memproses registrasi. Silakan coba lagi.');
    redirectTo('/pages/register.php');
}
