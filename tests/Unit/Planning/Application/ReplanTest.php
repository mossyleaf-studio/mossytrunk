<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Application;

use App\Planning\Application\ReleaseView;
use App\Planning\Application\ReplanLate\Replan;
use App\Planning\Domain\Exception\ReleaseMomentNotChosen;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\Release;
use App\Shared\Domain\BusinessTime;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class ReplanTest extends TestCase
{
    public function testAReleaseWithNoChosenMomentIsNotMoved(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, [new PlannedStep('Dessin', 1)]);
        $view = new ReleaseView((string) $release->id(), ['kind' => 'collection', 'id' => (string) new Ulid(), 'name' => 'Sous-bois'], '2026-07-09', null, false, [], [], 1, false);

        $this->expectException(ReleaseMomentNotChosen::class);
        (new Replan($release, $view, [], null, []))->apply();
    }
}
