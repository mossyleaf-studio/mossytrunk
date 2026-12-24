<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseSchedule;
use App\Planning\Domain\ScheduledStep;
use App\Shared\Domain\BusinessTime;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class PlacedStepsTest extends TestCase
{
    public function testPlacedStepsKeepTheDaysTheyWereGivenBeforeTheSameLastDay(): void
    {
        $release = $this->placed();

        self::assertSame([['2026-07-01', '2026-07-02'], ['2026-07-03', '2026-07-03']], self::dates($release->steps(), '2026-07-20'));
        self::assertEquals(PlannedStep::fromStored($release->steps()[0]->stored()), $release->steps()[0]);
    }

    public function testPlacedStepsAreDatedBackwardAgainOnceTheLastDayMoves(): void
    {
        self::assertSame([['2026-07-17', '2026-07-18'], ['2026-07-19', '2026-07-19']], self::dates($this->placed()->steps(), '2026-07-20', '2026-07-19'));
        self::assertSame([['2026-07-19', '2026-07-20'], ['2026-07-21', '2026-07-21']], self::dates($this->placed()->steps(), '2026-07-21'));
    }

    public function testAStepNeverKeepsDaysAfterTheStartOfTheNextPlacedStep(): void
    {
        $steps = [
            new PlannedStep('Dessin', 2, pinnedStart: '2026-07-03', pinnedEnd: '2026-07-04', placedFor: '2026-07-20'),
            new PlannedStep('Fait', 1, done: true),
            new PlannedStep('Photos', 1, pinnedStart: '2026-07-03', pinnedEnd: '2026-07-03', placedFor: '2026-07-20'),
        ];

        self::assertSame([['2026-06-30', '2026-07-01'], ['2026-07-02', '2026-07-02'], ['2026-07-03', '2026-07-03']], self::dates($steps, '2026-07-20'));
    }

    public function testPlacedStepsSharingADayBothKeepIt(): void
    {
        $steps = [
            new PlannedStep('Croquis', 0.5, pinnedStart: '2026-07-03', pinnedEnd: '2026-07-03', placedFor: '2026-07-20'),
            new PlannedStep('Photos', 0.5, pinnedStart: '2026-07-03', pinnedEnd: '2026-07-03', placedFor: '2026-07-20'),
        ];

        self::assertSame([['2026-07-03', '2026-07-03'], ['2026-07-03', '2026-07-03']], self::dates($steps, '2026-07-20'));
    }

    public function testTickingAPlacedStepKeepsItsDaysAndUntickingItDropsThem(): void
    {
        $release = $this->placed();

        $release->tick('Dessin', true);
        self::assertSame(['2026-07-01', '2026-07-02'], [$release->steps()[0]->pinnedStart, $release->steps()[0]->pinnedEnd]);

        $release->tick('Dessin', false);
        self::assertNull($release->steps()[0]->pinnedStart);
    }

    private function placed(): Release
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-21'), null, [new PlannedStep('Dessin', 2), new PlannedStep('Photos', 1)]);
        $release->place(ReleaseSchedule::startingOn(BusinessTime::at('2026-07-01'), $release->steps(), 1, null), BusinessTime::at('2026-07-20'));

        return $release;
    }

    /**
     * @param list<PlannedStep> $steps
     *
     * @return list<array{string, string}>
     */
    private static function dates(array $steps, string $placedFor, ?string $lastDay = null): array
    {
        return array_map(
            static fn (ScheduledStep $step): array => [$step->start->format('Y-m-d'), $step->end->format('Y-m-d')],
            ReleaseSchedule::endingOn(BusinessTime::at($lastDay ?? $placedFor), $steps, 1, null),
        );
    }
}
