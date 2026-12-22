<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Order\Application\DeleteOrder\DeleteOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Stock\Application\DismissDiscrepancy\DismissDiscrepancyHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\SellsFromStock;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MovedInventoryLineTest extends KernelTestCase
{
    use SellsFromStock;

    public function testAnInventoryLineFollowsItsItemWhenItIsMovedSoTheNextOrderExplainsTheGap(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 5)]));
        $this->clear();

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        $this->place('2026-07-11 18:00', [new RequestedLine($hoodie, 'M', 2)]);
        $this->clear();

        $line = $this->checks()[0]->lines[0];
        self::assertSame(1, $this->checks()[0]->unexplainedUnits);
        self::assertSame('Hoodie — M', $line['label']);
        self::assertSame(5, $this->product($hoodie)->onHand);
    }

    public function testAMovedInventoryLineSharesTheEventWithTheTargetsOwnLineAndAFullReleaseGivesBothBack(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->restock($hoodie, 'M', 10, 9_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 3), new RequestedLine($hoodie, 'M', 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 4), new CountedItem($hoodie, 'M', 6)]));
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        $late = $this->place('2026-07-11 18:00', [new RequestedLine($hoodie, 'M', 4)]);
        $this->clear();
        self::assertSame(1, $this->checks()[0]->unexplainedUnits);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $late->id());
        $this->clear();

        self::assertSame(5, $this->checks()[0]->unexplainedUnits);
        self::assertSame(10, $this->product($hoodie)->onHand);
    }

    #[DataProvider('countingOrders')]
    public function testAnInventoryCountingBothMovedItemsIsNotExplainedByTheOrdersTakenOnTheOtherItem(bool $shirtFirst): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->restock($hoodie, 'M', 10, 9_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 3), new RequestedLine($hoodie, 'M', 6)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, $shirtFirst ? [new CountedItem($this->tshirt, 'S', 5), new CountedItem($hoodie, 'M', 3)] : [new CountedItem($hoodie, 'M', 3), new CountedItem($this->tshirt, 'S', 5)]));
        $hoodies = $this->place('2026-07-11 15:00', [new RequestedLine($hoodie, 'M', 1)]);
        $this->place('2026-07-11 16:00', [new RequestedLine($this->tshirt, 'S', 2)]);
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        self::getContainer()->get(DeleteOrderHandler::class)((string) $hoodies->id());
        $this->clear();

        self::assertEquals([4 => 1, 7 => 0], array_column($this->checks()[0]->lines, 'unexplained', 'expected'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function countingOrders(): iterable
    {
        yield 'shirt counted first' => [true];
        yield 'hoodie counted first' => [false];
    }

    public function testADismissedInventoryLineIsMovedWithItsItem(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 5)]));
        $this->clear();
        self::getContainer()->get(DismissDiscrepancyHandler::class)($this->checks()[0]->id, $this->checks()[0]->lines[0]['id']);
        $this->clear();

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        $line = $this->checks()[0]->lines[0];
        self::assertSame(['Hoodie — M', true], [$line['label'], $line['dismissed']]);
    }
}
