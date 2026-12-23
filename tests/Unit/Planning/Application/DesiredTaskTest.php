<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Application;

use App\Planning\Application\MossyDew\DesiredTask;
use App\Planning\Domain\TaskContent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class DesiredTaskTest extends TestCase
{
    public function testItsExternalIdIsStableAndFitsMossyDew(): void
    {
        $release = new Ulid();
        $workspace = new Ulid();
        $task = new DesiredTask($release, 'Croquis', new TaskContent('Croquis', null, null, null, false), false, $workspace);

        self::assertSame('mossytrunk:'.$workspace.':'.$release.':'.substr(hash('sha256', 'Croquis'), 0, 32), $task->externalId());
        self::assertLessThanOrEqual(99, \strlen($task->externalId()));
    }
}
