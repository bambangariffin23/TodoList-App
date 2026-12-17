<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

bootstrapApp();

if (isAuthenticated()) {
    redirectTo('/pages/dashboard.php');
}

redirectTo('/pages/login.php');
