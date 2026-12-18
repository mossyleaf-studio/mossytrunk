<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Shared\Domain\ItemKey;
use App\Stock\Domain\ItemMoves;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class ItemMovesTest extends TestCase
{
    public function testWithoutMovesTheItemIsTheCurrentOne(): void
    {
        $current = new ItemKey(new Ulid(), null);

        self::assertSame($current, new ItemMoves()->itemAt(new Ulid(), $current));
    }

    public function testTheItemAtAMomentIsTheOneTheNextMoveLeft(): void
    {
        [$first, $second, $current] = [new ItemKey(new Ulid(), 'S'), new ItemKey(new Ulid(), null), new ItemKey(new Ulid(), null)];
        [$before, $firstMove, $between, $secondMove, $after] = [new Ulid(), new Ulid(), new Ulid(), new Ulid(), new Ulid()];

        $moves = new ItemMoves()->from($first, $firstMove)->from($second, $secondMove);

        self::assertSame($first, $moves->itemAt($before, $current));
        self::assertSame($second, $moves->itemAt($between, $current));
        self::assertSame($current, $moves->itemAt($after, $current));
        self::assertSame($current, $moves->itemAt($secondMove, $current));
        self::assertCount(2, $moves->entries());
    }
}
