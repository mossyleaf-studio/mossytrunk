<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\DeletionSelection;
use App\Order\Domain\Exception\TooManyOrdersDeleted;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\TestCase;

final class DeletionSelectionTest extends TestCase
{
    public function testAThousandDistinctOrdersAtMostAreDeletedAtOnce(): void
    {
        $ids = array_map(strval(...), range(1, 1_001));

        self::assertCount(1_000, new DeletionSelection([...\array_slice($ids, 0, 1_000), '1'])->orderIds);
        DomainExceptions::assertThrown(new TooManyOrdersDeleted(1_000), static fn () => new DeletionSelection($ids));
    }

    public function testAnOrderNamedInTwoLetterCasesIsDeletedOnce(): void
    {
        self::assertSame(['01MAPF9K9N1TESRNDDHRZD5HYM'], new DeletionSelection(['01MAPF9K9N1TESRNDDHRZD5HYM', '01mapf9k9n1tesrnddhrzd5hym'])->orderIds);
    }
}
