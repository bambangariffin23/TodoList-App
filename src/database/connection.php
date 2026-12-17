<?php

declare(strict_types=1);

/**
 * Membuat koneksi PDO baru ke MySQL / MariaDB dengan pengaturan keamanan standar.
 *
 * @throws RuntimeException jika koneksi database gagal tanpa membocorkan kredensial.
 */
function createPdoConnection(array $dbConfig): PDO
{
    $host = (string) ($dbConfig['host'] ?? '127.0.0.1');
    $port = (int) ($dbConfig['port'] ?? 3306);
    $dbName = (string) ($dbConfig['name'] ?? '');
    $charset = (string) ($dbConfig['charset'] ?? 'utf8mb4');
    $user = (string) ($dbConfig['user'] ?? '');
    $pass = (string) ($dbConfig['pass'] ?? '');

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbName, $charset);

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // Sinkronkan zona waktu sesi database dengan zona waktu aplikasi PHP (default Asia/Jakarta: +07:00)
        $offset = date('P');
        if (preg_match('/^[+-]\d{2}:\d{2}$/', $offset) === 1) {
            $pdo->exec("SET time_zone = '{$offset}'");
        }

        return $pdo;
    } catch (PDOException $e) {
        error_log('Database connection error: ' . $e->getMessage());
        throw new RuntimeException('Koneksi ke layanan database gagal.', 0, $e);
    }
}

/**
 * Mengembalikan koneksi PDO tunggal per request untuk menghemat batas koneksi shared hosting.
 */
function getPdoConnection(array $config): PDO
{
    static $instance = null;

    if ($instance instanceof PDO) {
        return $instance;
    }

    $instance = createPdoConnection($config['db'] ?? []);
    return $instance;
}
