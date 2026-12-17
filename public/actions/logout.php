<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();

requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/dashboard.php');

logoutUser($config);
redirectTo('/pages/login.php?logged_out=1');
