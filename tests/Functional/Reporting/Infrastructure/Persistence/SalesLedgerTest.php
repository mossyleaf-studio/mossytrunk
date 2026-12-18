<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reporting\Infrastructure\Persistence;

use App\Event\Domain\Event;
use App\Order\Application\ListOrders\OrderSummaries;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\PaymentMethod;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Domain\ProductRepository;
use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Application\SalesCalendar;
use App\Reporting\Application\SalesLedger;
use App\Reporting\Domain\Analysis\EventUnits;
use App\Reporting\Domain\Analysis\SellingDay;
use App\Reporting\Domain\ProductSales;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class SalesLedgerTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private Event $event;
    private Ulid $print;
    private Ulid $sticker;

    protected function setUp(): void
    {
        $user = self::actAsMemberOf();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $products = self::getContainer()->get(ProductRepository::class);
        $this->print = Ulid::fromString(self::createProduct('Forêt', 1_500, 300, ['A4', 'A3']));
        $this->sticker = Ulid::fromString(self::createProduct('Mousse', 400, 0, [], (string) self::getContainer()->get(CreateProductTypeHandler::class)('Sticker')->id()));
        $this->event = Event::schedule($user->workspace(), 'Salon', 'Lyon', DateRange::fromDates(new \DateTimeImmutable('2026-04-30'), new \DateTimeImmutable('2026-05-01')));
        $print = $products->get($this->print);
        $sticker = $products->get($this->sticker);

        $ref = new EventReference($this->event->id(), $this->event->name(), $this->event->period());
        $entityManager->persist($this->event);
        $orders = [
            Order::place('CMD-1', $this->event->workspace(), $ref, self::paris('2026-04-30 18:00'), new Basket([new OrderedItem($print->sellable('A4'), 2), new OrderedItem($sticker->sellable(null), 1)], [new AppliedDiscount('Lot', Money::cents(340))]), null, []),
            Order::place('CMD-2', $this->event->workspace(), $ref, new \DateTimeImmutable('2026-04-30T22:30:00+00:00'), new Basket([new OrderedItem($print->sellable('A3'), 1)]), null, []),
            Order::place('CMD-3', $this->event->workspace(), $ref, self::paris('2026-05-01 10:00'), new Basket([new OrderedItem(SellableItem::unknown('Badge', Money::cents(500)), 1)]), null, []),
            Order::place('CMD-4', $this->event->workspace(), $ref, self::paris('2026-05-01 11:00'), new Basket([new OrderedItem($print->sellable('A4'), 5)]), null, []),
        ];
        $orders[3]->refund(self::paris('2026-05-02 09:00'));
        foreach ($orders as $order) {
            $entityManager->persist($order);
        }
        $entityManager->flush();
        $entityManager->clear();
    }

    public function testTotalsCountUnrefundedOrdersInTheirParisMonthAndEvent(): void
    {
        $ledger = self::getContainer()->get(SalesLedger::class);

        $months = $ledger->totalsByMonth();
        ksort($months);
        self::assertSame(['2026-04', '2026-05'], array_keys($months));
        self::assertSame([1, 3_400, 340], [$months['2026-04']->orderCount, $months['2026-04']->grossSales->amount(), $months['2026-04']->discounts->amount()]);
        self::assertSame([2, 2_000], [$months['2026-05']->orderCount, $months['2026-05']->grossSales->amount()]);

        $event = $ledger->totalsOfEvent($this->event->id());
        self::assertSame([3, 5_400, 340, 5_060, 900], [$event->orderCount, $event->grossSales->amount(), $event->discounts->amount(), $event->turnover()->amount(), $event->costOfGoods->amount()]);
        self::assertEquals($event, $ledger->totalsByEvent()[(string) $this->event->id()]);
    }

    public function testTurnoverIsSplitByPaymentMethod(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $workspace = self::getContainer()->get(WorkspaceContext::class)->current();
        foreach ([['sale-1', PaymentMethod::Cash, 700], ['sale-2', PaymentMethod::Card, 1_100], ['sale-3', PaymentMethod::Cash, 200]] as [$sale, $method, $paid]) {
            $entityManager->persist(Order::imported('CMD-'.$sale, $workspace, null, null, [new OrderedItem(SellableItem::unknown('Montant', Money::cents($paid)), 1)], new ImportedReceipt('sumup', $sale, $sale, self::paris('2026-05-10 12:00'), Money::cents($paid), Money::zero(), $method, null, [], 'Remise SumUp', CostLabel::of('Frais')), []));
        }
        $entityManager->flush();

        $months = self::getContainer()->get(SalesLedger::class)->turnoverByMonthAndPayment();

        self::assertSame(['none' => 3_060], array_map(static fn (Money $turnover): int => $turnover->amount(), $months['2026-04']));
        self::assertEqualsCanonicalizing(['none' => 2_000, 'cash' => 900, 'card' => 1_100], array_map(static fn (Money $turnover): int => $turnover->amount(), $months['2026-05']));
    }

    public function testProductSalesAreAfterTheLinesShareOfTheDiscounts(): void
    {
        $ledger = self::getContainer()->get(ProductSalesLedger::class);

        $atEvent = $ledger->ofEvent($this->event->id());
        usort($atEvent, static fn (ProductSales $a, ProductSales $b): int => $a->label <=> $b->label);
        self::assertSame(
            [['Badge', 1, 500, 500, true], ['Forêt — A3', 1, 1_500, 1_500, false], ['Forêt — A4', 2, 3_000, 2_700, false], ['Sticker Mousse', 1, 400, 360, true]],
            array_map(static fn (ProductSales $sales): array => [$sales->label, $sales->quantity, $sales->gross->amount(), $sales->sales->amount(), $sales->unknownCost], $atEvent),
        );

        $year = $ledger->within(DateRange::year(2026));
        usort($year, static fn (ProductSales $a, ProductSales $b): int => $a->productName <=> $b->productName);
        self::assertSame([['Forêt', null, 3, 4_200], ['Sticker Mousse', null, 1, 360]], array_map(static fn (ProductSales $sales): array => [$sales->productName, $sales->variant, $sales->quantity, $sales->sales->amount()], $year));
        self::assertSame([[1, 2, 3_000], [0, 1, 400]], array_map(static fn (ProductSales $sales): array => [$sales->fullPriceUnits(), $sales->discountedUnits, $sales->discountedGross->amount()], $year));

        self::assertSame(2, $ledger->ofProduct($this->print, DateRange::fromDates(new \DateTimeImmutable('2026-04-01'), new \DateTimeImmutable('2026-04-30')))?->quantity);
        self::assertSame(3, $ledger->ofProduct($this->print)?->quantity);
        self::assertNull($ledger->ofProduct(new Ulid()));
    }

    public function testTheSalesCalendarCountsUnrefundedOrdersAndUnitsPerParisDayAndEvent(): void
    {
        $calendar = self::getContainer()->get(SalesCalendar::class);
        $year = DateRange::year(2026);

        self::assertSame(
            [['2026-04-30', 1, 'Salon', '2026-04-30', '2026-05-01'], ['2026-05-01', 2, 'Salon', '2026-04-30', '2026-05-01']],
            array_map(static fn (SellingDay $day): array => [$day->day, $day->orders, $day->event?->name, $day->event?->from, $day->event?->to], $calendar->days($year)),
        );
        $units = $calendar->unitsByEvent($year);
        usort($units, static fn (EventUnits $a, EventUnits $b): int => $b->units <=> $a->units);
        self::assertEquals(
            [new EventUnits($this->print, $this->event->id(), 3, '2026-04-30', '2026-05-01'), new EventUnits($this->sticker, $this->event->id(), 1, '2026-04-30', '2026-04-30')],
            $units,
        );
        self::assertSame([], $calendar->days(DateRange::year(2025)));

        self::actAsMemberOf('Autre atelier');
        self::assertSame([[], []], [$calendar->days($year), $calendar->unitsByEvent($year)]);
    }

    public function testOrdersListWarnsOnlyForLinesWhoseCostIsUnknown(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $ref = new EventReference($this->event->id(), $this->event->name(), $this->event->period());
        $order = Order::place('CMD-5', self::getContainer()->get(WorkspaceContext::class)->current(), $ref, self::paris('2026-05-01 12:00'), new Basket([new OrderedItem(SellableItem::unknown('Badge', Money::cents(400)), 1)]), null, []);
        $order->lineSet()->identify($order->lines()[0]->id(), self::getContainer()->get(ProductRepository::class)->get($this->sticker)->sellable(null), Money::zero());
        $entityManager->persist($order);
        $entityManager->flush();

        $summaries = self::getContainer()->get(OrderSummaries::class)->list($this->event->id());

        self::assertSame(['CMD-5' => 0, 'CMD-1' => 1], array_filter(array_column($summaries, 'unknownCosts', 'reference'), static fn (string $reference): bool => \in_array($reference, ['CMD-5', 'CMD-1'], true), ARRAY_FILTER_USE_KEY));
    }

    public function testLinesOutsideTheCatalogueCountInTheEventAndInNoProductReport(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $ref = new EventReference($this->event->id(), $this->event->name(), $this->event->period());
        $entityManager->persist(Order::imported('CMD-6', self::getContainer()->get(WorkspaceContext::class)->current(), $ref, null, [
            (new OrderedItem(SellableItem::outsideCatalogue('Tasse', 'Bleue', Money::cents(700)), 1))->costing(Money::zero()),
            (new OrderedItem(SellableItem::outsideCatalogue('Mug', null, Money::cents(300)), 2))->costing(Money::zero()),
            (new OrderedItem(SellableItem::unknown('Montant', Money::cents(100)), 1))->costing(Money::zero()),
        ], new ImportedReceipt('sumup', 'S6', 'S6', self::paris('2026-05-01 12:00'), Money::cents(1_400), Money::zero(), PaymentMethod::Cash, null, [], 'Remise SumUp', CostLabel::of('Frais')), []));
        $entityManager->flush();
        $entityManager->clear();

        $atEvent = self::getContainer()->get(ProductSalesLedger::class)->ofEvent($this->event->id());
        $withoutProduct = array_filter($atEvent, static fn (ProductSales $sales): bool => null === $sales->productId);
        usort($withoutProduct, static fn (ProductSales $a, ProductSales $b): int => $a->label <=> $b->label);

        self::assertSame([['Montant', 2, 600, true], ['Mug', 2, 600, false], ['Tasse — Bleue', 1, 700, false]], array_map(static fn (ProductSales $sales): array => [$sales->label, $sales->quantity, $sales->sales->amount(), $sales->unknownCost], $withoutProduct));
        self::assertSame(self::getContainer()->get(SalesLedger::class)->totalsOfEvent($this->event->id())->turnover()->amount(), array_sum(array_map(static fn (ProductSales $sales): int => $sales->sales->amount(), $atEvent)));
        self::assertSame([], array_filter(self::getContainer()->get(ProductSalesLedger::class)->within(DateRange::year(2026)), static fn (ProductSales $sales): bool => null === $sales->productId));
        $summary = array_values(array_filter(self::getContainer()->get(OrderSummaries::class)->list($this->event->id()), static fn ($order): bool => 'CMD-6' === $order->reference))[0];
        self::assertSame([1, 0], [$summary->unidentifiedLines, $summary->unknownCosts]);
    }

    public function testOrderSummariesReadTheRecordedFigures(): void
    {
        $summaries = self::getContainer()->get(OrderSummaries::class)->list($this->event->id());

        self::assertSame(['CMD-4', 'CMD-3', 'CMD-2', 'CMD-1'], array_column($summaries, 'reference'));
        self::assertSame([3_400, 340, 3_060, 3, 0, 1], [$summaries[3]->subtotal, $summaries[3]->discountTotal, $summaries[3]->total, $summaries[3]->itemCount, $summaries[3]->unidentifiedLines, $summaries[3]->unknownCosts]);
        self::assertSame(3_060 - 600, $summaries[3]->profit);
        self::assertSame(['Salon', '2026-04-30T18:00:00+02:00'], [$summaries[3]->eventName, $summaries[3]->placedAt]);
        self::assertSame(1, $summaries[1]->unidentifiedLines);
        self::assertNotNull($summaries[0]->refundedAt);
        self::assertSame([], self::getContainer()->get(OrderSummaries::class)->list(new Ulid()));
    }

    private static function paris(string $localTime): \DateTimeImmutable
    {
        return BusinessTime::at($localTime);
    }
}
