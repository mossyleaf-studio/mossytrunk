<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Overlap;

use Symfony\Component\Dotenv\Dotenv;

require '/work/vendor/autoload.php';
foreach (['Pause', 'Request', 'Shop', 'Database', 'Overlap'] as $class) {
    require __DIR__."/{$class}.php";
}
(new Dotenv())->bootEnv('/work/.env');

$options = getopt('', ['lane:', 'lanes:', 'first:', 'second:']);
[$lane, $lanes] = [(int) ($options['lane'] ?? 0), (int) ($options['lanes'] ?? 1)];

$one = new Request('test', false);
$two = new Request('test', false);
$one->failsOnLockWait = true;
$two->failsOnLockWait = true;
$one->boot();
$two->boot();
$shop = Shop::open($one);
$two->user = $one->user;
$database = new Database($one->connection()->getParams());
$overlap = new Overlap($database, $one, $two, $shop->calls());

if (isset($options['first'], $options['second'])) {
    echo $overlap->explain($options['first'], $options['second']);
    exit(null === $overlap->broken($options['first'], $options['second']) ? 0 : 1);
}

$names = array_keys($shop->calls());
foreach ($names as $index => $first) {
    foreach ($names as $offset => $second) {
        if (($index * \count($names) + $offset) % $lanes === $lane) {
            echo null === $overlap->broken($first, $second) ? 'ok' : 'BROKEN', "\t{$first}\t{$second}\n";
        }
    }
}
