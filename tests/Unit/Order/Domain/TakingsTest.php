<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\Taking;
use App\Order\Domain\Takings;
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

    public function testTheLatestUnitsAreTakenFirst(): void
    {
        [$first, $second, $third] = [new Ulid(), new Ulid(), new Ulid()];
        $takings = Takings::at($first, 3)->plus(Takings::at($second, 2))->plus(Takings::at($third, 4));

        self::assertSame([[(string) $third, 3]], $this->shown($takings->latest(3)));
        self::assertSame([[(string) $second, 2], [(string) $third, 4]], $this->shown($takings->latest(6)));
        self::assertSame([[(string) $first, 1], [(string) $second, 2], [(string) $third, 4]], $this->shown($takings->latest(7)));
        self::assertSame(9, $takings->latest(20)->quantity());
        self::assertSame([], $takings->latest(0)->entries());
    }

    /**
     * @return list<array{string, int}>
     */
    private function shown(Takings $takings): array
    {
        return array_map(static fn (Taking $taking): array => [(string) $taking->takenWith, $taking->quantity], $takings->entries());
    }
}
