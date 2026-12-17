<?php

declare(strict_types=1);

/**
 * Memvalidasi input registrasi pengguna di sisi server.
 *
 * @return array{valid: bool, username: string, errors: array<string, string>}
 */
function validateRegistrationInput(string $username, string $password, string $passwordConfirm): array
{
    $cleanUsername = trim($username);
    $errors = [];

    if ($cleanUsername === '') {
        $errors['username'] = 'Username wajib diisi.';
    } else {
        $len = function_exists('mb_strlen') ? mb_strlen($cleanUsername, 'UTF-8') : strlen($cleanUsername);
        if ($len < 3 || $len > 50) {
            $errors['username'] = 'Username harus terdiri dari 3 hingga 50 karakter.';
        } elseif (preg_match('/^[a-zA-Z0-9_.-]+$/', $cleanUsername) !== 1) {
            $errors['username'] = 'Username hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
        }
    }

    if ($password === '') {
        $errors['password'] = 'Password wajib diisi.';
    } else {
        $passLen = strlen($password);
        if ($passLen < 8) {
            $errors['password'] = 'Password minimal 8 karakter.';
        } elseif ($passLen > 72) {
            $errors['password'] = 'Password maksimal 72 karakter.';
        }
    }

    if ($passwordConfirm === '') {
        $errors['password_confirm'] = 'Konfirmasi password wajib diisi.';
    } elseif ($password !== $passwordConfirm) {
        $errors['password_confirm'] = 'Konfirmasi password tidak cocok.';
    }

    return [
        'valid' => $errors === [],
        'username' => $cleanUsername,
        'errors' => $errors,
    ];
}

/**
 * Memvalidasi input login pengguna di sisi server.
 *
 * @return array{valid: bool, username: string, message: string}
 */
function validateLoginInput(string $username, string $password): array
{
    $cleanUsername = trim($username);

    if ($cleanUsername === '' || $password === '') {
        return [
            'valid' => false,
            'username' => $cleanUsername,
            'message' => 'Username dan password wajib diisi.',
        ];
    }

    return [
        'valid' => true,
        'username' => $cleanUsername,
        'message' => '',
    ];
}

/**
 * Memeriksa apakah registrasi pengguna baru diizinkan oleh konfigurasi aplikasi.
 */
function isRegistrationAllowed(array $config): bool
{
    return (bool) ($config['app']['allow_registration'] ?? true);
}

/**
 * Mendaftarkan pengguna baru menggunakan PDO prepared statements dan password_hash().
 *
 * @return array{success: bool, user_id?: int, message: string, errors?: array<string, string>}
 */
function registerUser(
    PDO $pdo,
    array $config,
    string $username,
    string $password,
    string $passwordConfirm
): array {
    if (!isRegistrationAllowed($config)) {
        return [
            'success' => false,
            'message' => 'Registrasi pengguna baru saat ini dinonaktifkan.',
            'errors' => ['general' => 'Registrasi dinonaktifkan.'],
        ];
    }

    $validation = validateRegistrationInput($username, $password, $passwordConfirm);
    if (!$validation['valid']) {
        $firstError = reset($validation['errors']);
        return [
            'success' => false,
            'message' => is_string($firstError) ? $firstError : 'Data registrasi tidak valid.',
            'errors' => $validation['errors'],
        ];
    }

    $cleanUsername = $validation['username'];

    try {
        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
        $checkStmt->execute([':username' => $cleanUsername]);
        if ($checkStmt->fetch() !== false) {
            return [
                'success' => false,
                'message' => 'Username sudah digunakan. Silakan pilih username lain.',
                'errors' => ['username' => 'Username sudah digunakan.'],
            ];
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $now = nowDateTime();

        $insertStmt = $pdo->prepare(
            'INSERT INTO users (username, password_hash, created_at, updated_at)
             VALUES (:username, :password_hash, :created_at, :updated_at)'
        );
        $insertStmt->execute([
            ':username' => $cleanUsername,
            ':password_hash' => $passwordHash,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        return [
            'success' => true,
            'user_id' => (int) $pdo->lastInsertId(),
            'message' => 'Registrasi berhasil. Silakan login.',
        ];
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return [
                'success' => false,
                'message' => 'Username sudah digunakan. Silakan pilih username lain.',
                'errors' => ['username' => 'Username sudah digunakan.'],
            ];
        }

        error_log('Registration error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Terjadi gangguan saat memproses registrasi. Silakan coba lagi.',
        ];
    }
}

/**
 * Mengautentikasi pengguna dengan password_verify() dan meregenerasi session ID setelah login berhasil.
 *
 * @return array{success: bool, user_id?: int, message: string}
 */
function loginUser(
    PDO $pdo,
    string $username,
    string $password,
    ?callable $regenerateSessionFn = null
): array {
    $validation = validateLoginInput($username, $password);
    if (!$validation['valid']) {
        return [
            'success' => false,
            'message' => $validation['message'],
        ];
    }

    $cleanUsername = $validation['username'];

    if (strlen($password) > 1024) {
        return [
            'success' => false,
            'message' => 'Username atau password salah.',
        ];
    }

    try {
        $stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => $cleanUsername]);
        $user = $stmt->fetch();

        if (!is_array($user) || !password_verify($password, (string) $user['password_hash'])) {
            return [
                'success' => false,
                'message' => 'Username atau password salah.',
            ];
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash, updated_at = :updated_at WHERE id = :id');
            $rehashStmt->execute([
                ':hash' => $newHash,
                ':updated_at' => nowDateTime(),
                ':id' => (int) $user['id'],
            ]);
        }

        $regenerator = $regenerateSessionFn ?? 'regenerateAuthSession';
        $regenerator();

        $_SESSION['auth'] = [
            'user_id' => (int) $user['id'],
            'username' => (string) $user['username'],
            'logged_in_at' => nowDateTime(),
        ];

        rotateCsrfToken();

        return [
            'success' => true,
            'user_id' => (int) $user['id'],
            'message' => 'Login berhasil.',
        ];
    } catch (PDOException $e) {
        error_log('Login error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Terjadi gangguan saat memproses login. Silakan coba lagi.',
        ];
    }
}

/**
 * Mengakhiri sesi autentikasi pengguna.
 */
function logoutUser(array $config): void
{
    unset($_SESSION['auth']);
    destroyAppSession($config);
}
