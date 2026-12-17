<?php

declare(strict_types=1);

require_once __DIR__ . '/integration/AuthTest.php';
require_once __DIR__ . '/security/AuthSecurityTest.php';
require_once __DIR__ . '/integration/TaskTest.php';
require_once __DIR__ . '/security/TaskSecurityTest.php';
require_once __DIR__ . '/integration/CategoryTest.php';
require_once __DIR__ . '/integration/DeadlineTest.php';
require_once __DIR__ . '/integration/TaskEditTest.php';
require_once __DIR__ . '/integration/TaskFilterTest.php';
require_once __DIR__ . '/integration/DeadlineReminderTest.php';
require_once __DIR__ . '/integration/TelegramTest.php';

$stats = [
    'passed' => 0,
    'failed' => 0,
];

echo "=== Menjalankan Pengujian Backend (MVP + Phase 2) ===\n\n";

runAuthIntegrationTests($stats);
runAuthSecurityTests($stats);
runTaskIntegrationTests($stats);
runTaskSecurityTests($stats);
runCategoryIntegrationTests($stats);
runDeadlineIntegrationTests($stats);
runTaskEditIntegrationTests($stats);
runTaskFilterIntegrationTests($stats);
runDeadlineReminderIntegrationTests($stats);
runTelegramIntegrationTests($stats);

echo "\nRingkasan: {$stats['passed']} lulus, {$stats['failed']} gagal.\n";

exit($stats['failed'] > 0 ? 1 : 0);
