<?php

declare(strict_types=1);

require_once __DIR__ . '/integration/AuthTest.php';
require_once __DIR__ . '/security/AuthSecurityTest.php';

$stats = [
    'passed' => 0,
    'failed' => 0,
];

echo "=== Menjalankan Pengujian Tahap 3: Backend Authentication ===\n\n";

runAuthIntegrationTests($stats);
runAuthSecurityTests($stats);

echo "\nRingkasan: {$stats['passed']} lulus, {$stats['failed']} gagal.\n";

exit($stats['failed'] > 0 ? 1 : 0);
