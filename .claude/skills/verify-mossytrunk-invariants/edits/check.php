<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Edits;

use MossytrunkInvariants\History\Generated;
use MossytrunkInvariants\Overlap\Database;
use MossytrunkInvariants\Overlap\Request;
use Symfony\Component\Dotenv\Dotenv;

require '/work/vendor/autoload.php';
foreach (['history/Generated', 'overlap/Pause', 'overlap/Request', 'overlap/Database', 'edits/Shop', 'edits/State', 'edits/Rules', 'edits/Steps'] as $file) {
    require dirname(__DIR__)."/{$file}.php";
}

$options = getopt('', ['lane:', 'lanes:', 'kinds']);
if (isset($options['kinds'])) {
    echo implode("\n", Steps::KINDS), "\n";
    exit(0);
}
[$lane, $lanes] = [(int) ($options['lane'] ?? 0), (int) ($options['lanes'] ?? 1)];
(new Dotenv())->bootEnv('/work/.env');

$request = new Request('test', false);
$request->catches = true;
$request->boot();
$shop = Shop::open($request);
$database = new Database($request->connection()->getParams());
$database->remember();
$steps = new Steps($request, $shop, $database);
$count = Generated::count(1_800);

$failure = Generated::firstFailure(Steps::history(...), $steps->problemAfter(...), $count, $lane, $lanes, $steps->narrated(...));
foreach (array_keys($steps->accepted) as $kind) {
    echo "accepted\t{$kind}\n";
}
echo "histories\t", intdiv($count, $lanes) + ($lane < $count % $lanes ? 1 : 0), "\n";
echo $failure ?? '', "\n";
