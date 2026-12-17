<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$savePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'todo_test_sess_' . bin2hex(random_bytes(4));
mkdir($savePath, 0777, true);
ini_set('session.save_path', $savePath);

$config = loadAppConfig();
startAppSession($config);
$before = session_id();
regenerateAuthSession();
$after = session_id();
destroyAppSession($config);

foreach (glob($savePath . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
    @unlink($file);
}
@rmdir($savePath);

echo json_encode(['before' => $before, 'after' => $after]);
