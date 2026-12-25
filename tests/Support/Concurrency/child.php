<?php

declare(strict_types=1);

use App\Commission\Domain\DocumentKind;
use App\Tests\Support\Concurrency\ConcurrencyKernel;
use App\Tests\Support\Concurrency\ConcurrentShop;

require \dirname(__DIR__, 2).'/bootstrap.php';

/** @var list<string> $argv */
$kernel = new ConcurrencyKernel('test', true);
$kernel->boot();
$shop = new ConcurrentShop($kernel);

echo json_encode(match ($argv[1]) {
    'boot' => [],
    'setup' => $shop->open(),
    'invoicing-setup' => $shop->openInvoicing(),
    'invoice' => $shop->generate($argv[2], $argv[3], DocumentKind::Invoice),
    'quote' => $shop->generate($argv[2], $argv[3], DocumentKind::Quote),
    'order' => $shop->order($argv[2], $argv[3], (int) $argv[4]),
    'put' => $shop->put($argv[2], $argv[3], $argv[4]),
    'sign-in' => $shop->signInAs($argv[2], $argv[3], $argv[4] ?? null),
    'connect-etsy' => $shop->connectEtsy($argv[2]),
    'authorize-etsy' => $shop->authorizeEtsy($argv[2]),
    default => throw new InvalidArgumentException($argv[1]),
}, \JSON_THROW_ON_ERROR);
