<?php

declare(strict_types=1);

$pdo = new PDO('pgsql:host=database;dbname=app', 'app', 'app', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
for ($lane = 0; $lane < (int) $argv[1]; ++$lane) {
    $pdo->exec("DROP DATABASE IF EXISTS app_test{$lane} WITH (FORCE)");
    $pdo->exec("CREATE DATABASE app_test{$lane} TEMPLATE app_test");
}
