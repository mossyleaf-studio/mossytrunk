<?php

declare(strict_types=1);

use App\Tests\Support\Concurrency\ConcurrencyKernel;
use App\Tests\Support\Concurrency\ConcurrentShop;

require \dirname(__DIR__, 2).'/bootstrap.php';

/** @var list<string> $argv */
$kernel = new ConcurrencyKernel('test', true);
$kernel->boot();
$shop = new ConcurrentShop($kernel);

echo json_encode('setup' === $argv[1] ? $shop->open() : $shop->order($argv[2], $argv[3], (int) $argv[4]), \JSON_THROW_ON_ERROR);
