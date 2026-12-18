<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Domain\EventRepository;
use App\Order\Application\OrderPlacement;
use App\Order\Application\OrderPricing;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\RequestedLine;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\OrderedItem;
use App\Product\Domain\ProductRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\Money;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class OrderPlacementTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;
    private string $sticker;
    private string $eventId;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(
            new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')),
        );
        $this->sticker = self::createProduct('Sticker', 400, 80);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('3 stickers pour 10 €', 1_000, DiscountRules::product($this->sticker, 3)));
    }

    public function testAManualOrderOnAnEventIsDiscountedAnnotatedAndReferenced(): void
    {
        $event = self::getContainer()->get(EventRepository::class)->get(Ulid::fromString($this->eventId));
        $command = new PlaceOrder(new \DateTimeImmutable('2026-07-10 15:30'), [new RequestedLine($this->sticker, null, 3)], [], 'gift');

        $order = $this->placement()->manual($command, self::getContainer()->get(SalesChannelRepository::class)->main(), $event);

        self::assertSame(1_000, $order->figures()->total()->amount());
        self::assertSame('gift', $order->note());
        self::assertSame($this->eventId, (string) $order->eventId());
        self::assertNotSame('', $order->reference());
    }

    public function testAnImportedOrderGetsTheRulesDiscountsOnlyWhenRulesAreGiven(): void
    {
        $event = self::getContainer()->get(EventRepository::class)->get(Ulid::fromString($this->eventId));
        $items = [new OrderedItem(self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($this->sticker))->sellable(null), 3)];
        $receipt = new ImportedReceipt('sumup', 'TX1', 'TX1', new \DateTimeImmutable('2026-07-10 15:30'), Money::cents(1_000), Money::zero(), null, null, [], 'Remise', CostLabel::of('Frais'));
        $rules = self::getContainer()->get(OrderPricing::class)->rules();

        $discounted = $this->placement()->imported($event->workspace(), $event, null, $items, [], $receipt, $rules);
        $plain = $this->placement()->imported($event->workspace(), $event, null, $items, [], $receipt, null);

        self::assertSame(['3 stickers pour 10 €'], array_map(static fn ($discount) => $discount->label, $discounted->appliedDiscounts()));
        self::assertSame(['Remise'], array_map(static fn ($discount) => $discount->label, $plain->appliedDiscounts()));
        self::assertNotSame($discounted->reference(), $plain->reference());
    }

    public function testAGiftReceivedAtZeroSellsWithAKnownZeroCostWhileAnUnpricedProductDoesNot(): void
    {
        $event = self::getContainer()->get(EventRepository::class)->get(Ulid::fromString($this->eventId));
        $gift = self::createProduct('Gift', 300);
        $unpriced = self::createProduct('Unpriced', 300);
        self::getContainer()->get(RestockHandler::class)(new Restock($gift, null, 5, 0));
        $command = new PlaceOrder(new \DateTimeImmutable('2026-07-10 15:30'), [new RequestedLine($gift, null, 1), new RequestedLine($unpriced, null, 1)]);

        $order = $this->placement()->manual($command, self::getContainer()->get(SalesChannelRepository::class)->main(), $event);

        self::assertSame(1, $order->lineSet()->unknownCosts());
        self::assertSame([0, 0], array_map(static fn ($line): int => $line->cost()->amount(), $order->lines()));
    }

    private function placement(): OrderPlacement
    {
        return self::getContainer()->get(OrderPlacement::class);
    }
}
