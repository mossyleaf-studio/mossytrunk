<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

date_default_timezone_set($_SERVER['TEST_TIMEZONE'] ?? $_ENV['TEST_TIMEZONE'] ?? getenv('TEST_TIMEZONE') ?: 'UTC');

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
