<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\Taking;
use App\Order\Domain\Takings;
use App\Shared\Domain\ItemKey;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class TakingsTest extends TestCase
{
    public function testUnitsTakenAtAnotherMomentKeepTheirOwn(): void
    {
        [$first, $second] = [new Ulid(), new Ulid()];

        $takings = Takings::at($second, 2)->plus(Takings::at($first, 3));

        self::assertSame(5, $takings->quantity());
        self::assertSame([[(string) $first, 3], [(string) $second, 2]], $this->shown($takings));
    }

    public function testSeveralMomentsJoinAtOnce(): void
    {
        [$first, $second, $third] = [new Ulid(), new Ulid(), new Ulid()];

        $takings = Takings::at($first, 1)->plus(Takings::at($third, 2)->plus(Takings::at($second, 3)));

        self::assertSame([[(string) $first, 1], [(string) $second, 3], [(string) $third, 2]], $this->shown($takings));
    }

    public function testUnitsTakenAtTheSameMomentJoin(): void
    {
        $moment = new Ulid();

        $takings = Takings::at($moment, 2)->plus(Takings::at($moment, 1));

        self::assertSame([[(string) $moment, 3]], $this->shown($takings));
    }

    public function testTakingsNotYetCountedByTheirOwnItemAreCountedFromTheGivenMoment(): void
    {
        [$first, $second, $moment] = [new Ulid(), new Ulid(), new Ulid()];
        $takings = Takings::at($first, 1)->plus(Takings::at($second, 2));

        $restamped = $takings->countedFrom(static fn (Ulid $since): bool => $since->equals($second), $moment);

        self::assertSame([$first, $moment], array_map(static fn (Taking $taking): Ulid => $taking->countedSince(), $restamped->entries()));
        self::assertSame([$first, $second], array_map(static fn (Taking $taking): Ulid => $taking->takenWith, $restamped->entries()));
        self::assertSame(3, $restamped->quantity());
    }

    public function testATakingJudgedAgainstTheMomentItWasRestampedFrom(): void
    {
        [$taken, $moment, $later] = [new Ulid(), new Ulid(), new Ulid()];
        $takings = Takings::at($taken, 2)->countedFrom(static fn (): bool => true, $moment);

        $again = $takings->countedFrom(static fn (Ulid $since): bool => $since->equals($moment), $later);

        self::assertTrue($again->entries()[0]->countedSince()->equals($later));
        self::assertTrue($takings->entries()[0]->countedSince()->equals($moment));
    }

    public function testJoiningTakingsOfTheSameMomentKeepsTheMomentTheyAreCountedFrom(): void
    {
        [$taken, $moment] = [new Ulid(), new Ulid()];
        $restamped = Takings::at($taken, 2)->countedFrom(static fn (): bool => true, $moment);

        self::assertTrue($restamped->plus(Takings::at($taken, 1))->entries()[0]->countedSince()->equals($moment));
        self::assertTrue(Takings::at($taken, 1)->plus($restamped)->entries()[0]->countedSince()->equals($moment));
    }

    public function testUnitsTakenAtTheSameMomentFromAnotherItemStayApart(): void
    {
        $moment = new Ulid();
        [$shirt, $print] = [new ItemKey(new Ulid(), 'S'), new ItemKey(new Ulid(), null)];

        $takings = Takings::at($moment, 2, $shirt)->plus(Takings::at($moment, 1, $print))->plus(Takings::at($moment, 3, $shirt));

        self::assertSame([[5, $shirt], [1, $print]], array_map(static fn (Taking $taking): array => [$taking->quantity, $taking->item], $takings->entries()));
    }

    public function testRestampingKeepsTheItemTheUnitsWereTakenFrom(): void
    {
        $item = new ItemKey(new Ulid(), null);

        $restamped = Takings::at(new Ulid(), 2, $item)->countedFrom(static fn (): bool => true, new Ulid());

        self::assertSame($item, $restamped->entries()[0]->item);
    }

    public function testTheNewestTakingsComeFirst(): void
    {
        [$first, $second, $third] = [new Ulid(), new Ulid(), new Ulid()];
        $takings = Takings::at($second, 2)->plus(Takings::at($third, 4))->plus(Takings::at($first, 3));

        self::assertSame(
            [[(string) $third, 4], [(string) $second, 2], [(string) $first, 3]],
            array_map(static fn (Taking $taking): array => [(string) $taking->takenWith, $taking->quantity], $takings->newestFirst()),
        );
    }

    /**
     * @return list<array{string, int}>
     */
    private function shown(Takings $takings): array
    {
        return array_map(static fn (Taking $taking): array => [(string) $taking->takenWith, $taking->quantity], $takings->entries());
    }
}
