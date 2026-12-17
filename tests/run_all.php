<?php

declare(strict_types=1);

require_once __DIR__ . '/integration/AuthTest.php';
require_once __DIR__ . '/security/AuthSecurityTest.php';
require_once __DIR__ . '/integration/TaskTest.php';
require_once __DIR__ . '/security/TaskSecurityTest.php';

$stats = [
    'passed' => 0,
    'failed' => 0,
];

echo "=== Menjalankan Pengujian Backend (Auth & Task Management MVP) ===\n\n";

runAuthIntegrationTests($stats);
runAuthSecurityTests($stats);
runTaskIntegrationTests($stats);
runTaskSecurityTests($stats);

echo "\nRingkasan: {$stats['passed']} lulus, {$stats['failed']} gagal.\n";

exit($stats['failed'] > 0 ? 1 : 0);
