<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Application\UpdateEvent\UpdateEvent;
use App\Event\Application\UpdateEvent\UpdateEventHandler;
use App\Event\Domain\Exception\OrdersOutsidePeriod;
use App\Order\Application\AnnotateOrder\AnnotateOrderHandler;
use App\Order\Application\DeleteOrder\DeleteOrderHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\ListMergeCandidates\ListMergeCandidatesHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\PreviewOrder\PreviewOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Exception\InvalidOrderQuantity;
use App\Order\Domain\Exception\NoEventOnOrderDate;
use App\Order\Domain\Exception\OrderOutsideEvent;
use App\Product\Application\RecordSellingPrice\RecordSellingPriceHandler;
use App\Product\Application\SetChannelPrice\SetChannelPriceHandler;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\BusinessTime;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;

final class OrderUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;
    private string $eventId;
    private string $sticker;
    private string $tshirt;
    private string $rule;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(
            new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')),
        );
        $this->sticker = (string) self::createProduct('Sticker', 400, 80);
        $this->tshirt = (string) self::createProduct('T-shirt', 2_000, 900, ['S', 'M']);
        $this->rule = (string) self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('3 stickers pour 10 €', 1_000, DiscountRules::product($this->sticker, 3)));
    }

    public function testPlaceOrderLinksEventAndAppliesDiscounts(): void
    {
        $order = $this->place('2026-07-10 15:30', [new RequestedLine($this->sticker, null, 3), new RequestedLine($this->tshirt, 'M', 1)]);
        self::getContainer()->get('doctrine')->getManager()->clear();

        $view = self::getContainer()->get(GetOrderHandler::class)((string) $order->id());
        self::assertSame('Japan Expo', $view->event['name'] ?? null);
        self::assertSame('Marchés', $view->channelName, 'a manual order goes on the main market channel');
        self::assertSame(3_200, $view->subtotal);
        self::assertSame([['label' => '3 stickers pour 10 €', 'amount' => 200, 'ruleId' => $this->rule]], $view->discounts);
        self::assertSame(3_000, $view->total);
        self::assertSame(1_140, $view->costOfGoods);
        self::assertSame(1_860, $view->margin);
        self::assertSame('2026-07-10T15:30:00+02:00', $view->placedAt);
    }

    public function testAnOrderAndItsMergeCandidatesShowTheEventsCurrentName(): void
    {
        $order = $this->place('2026-07-10 15:30', [new RequestedLine($this->sticker, null, 1)]);
        $other = $this->place('2026-07-10 15:35', [new RequestedLine($this->sticker, null, 1)]);
        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($this->eventId, 'Japan Expo 2026', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        self::getContainer()->get('doctrine')->getManager()->clear();

        self::assertSame('Japan Expo 2026', self::getContainer()->get(GetOrderHandler::class)((string) $order->id())->event['name'] ?? null);
        $candidates = self::getContainer()->get(ListMergeCandidatesHandler::class)((string) $order->id());
        self::assertSame([(string) $other->id(), 'Japan Expo 2026'], [$candidates[0]->id, $candidates[0]->eventName]);
    }

    public function testOrderOutsideAnyEventIsRejected(): void
    {
        try {
            $this->place('2026-07-13 10:00', [new RequestedLine($this->sticker, null, 1)]);
            self::fail('An order outside any event must be rejected.');
        } catch (NoEventOnOrderDate $exception) {
            $message = self::getContainer()->get(TranslatorInterface::class)->trans($exception->getMessage(), $exception->parameters(), 'exceptions', 'fr');
            self::assertStringStartsWith('Aucun événement le 13/07/2026.', $message);
        }
    }

    public function testAnOrderOnAChannelWithoutEventsTakesItsPricesAndKeepsAComment(): void
    {
        $gifts = (string) self::getContainer()->get(CreateChannelHandler::class)('Cadeaux', ChannelKind::Direct, null);
        self::getContainer()->get(SetChannelPriceHandler::class)($this->sticker, $gifts, 0);
        $order = self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(BusinessTime::at('2026-07-10 15:30'), [new RequestedLine($this->sticker, null, 1)], [], '  Cadeau pour Léa  ', $gifts));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $view = self::getContainer()->get(GetOrderHandler::class)((string) $order->id());
        self::assertSame([null, 'Cadeaux', 'manual', 'Cadeau pour Léa', 0], [$view->event, $view->channelName, $view->source, $view->note, $view->total], 'no event even on the day of an event');
        self::assertSame(0, self::getContainer()->get(PreviewOrderHandler::class)(BusinessTime::at('2026-07-10 15:30'), [new RequestedLine($this->sticker, null, 1)], [], $gifts)->total);

        self::getContainer()->get(AnnotateOrderHandler::class)((string) $order->id(), 'Cadeau pour Paul');
        self::assertSame('Cadeau pour Paul', self::getContainer()->get(GetOrderHandler::class)((string) $order->id())->note);
        self::getContainer()->get(AnnotateOrderHandler::class)((string) $order->id(), ' ');
        self::assertNull(self::getContainer()->get(GetOrderHandler::class)((string) $order->id())->note);
    }

    public function testAnOrderOnAMarketChannelGoesToTheChosenEventWhichMustCoverItsDate(): void
    {
        $order = self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(BusinessTime::at('2026-07-11 10:00'), [new RequestedLine($this->sticker, null, 1)], [], null, null, $this->eventId));
        self::assertSame($this->eventId, (string) $order->eventId());

        $this->expectException(OrderOutsideEvent::class);
        self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(BusinessTime::at('2026-07-13 10:00'), [new RequestedLine($this->sticker, null, 1)], [], null, null, $this->eventId));
    }

    public function testQuantityMustBePositive(): void
    {
        $this->expectException(InvalidOrderQuantity::class);

        $this->place('2026-07-10 15:30', [new RequestedLine($this->sticker, null, 0)]);
    }

    public function testAnOrderTakesThePriceOfItsDayAndItsDiscountsFollow(): void
    {
        self::getContainer()->get(RecordSellingPriceHandler::class)($this->sticker, 350, '2026-07-01');

        $preview = self::getContainer()->get(PreviewOrderHandler::class)(new \DateTimeImmutable('2026-07-10 15:30'), [new RequestedLine($this->sticker, null, 3)]);
        self::assertSame([1_050, 50, 1_000], [$preview->subtotal, $preview->discountTotal, $preview->total]);

        $order = $this->place('2026-07-10 15:30', [new RequestedLine($this->sticker, null, 1)]);
        self::assertSame(350, $order->lines()[0]->unitPrice()->amount());
    }

    public function testPreviewMatchesPlacedOrder(): void
    {
        $preview = self::getContainer()->get(PreviewOrderHandler::class)(
            new \DateTimeImmutable('2026-07-10 15:30'),
            [new RequestedLine($this->sticker, null, 7)],
        );

        $order = $this->place('2026-07-10 15:30', [new RequestedLine($this->sticker, null, 7)]);

        self::assertSame([2_800, 400, 2_400], [$preview->subtotal, $preview->discountTotal, $preview->total]);
        self::assertSame([$preview->subtotal, $preview->discountTotal, $preview->total], [$order->figures()->subtotal()->amount(), $order->figures()->discountTotal()->amount(), $order->figures()->total()->amount()]);
    }

    public function testListFilterAndDelete(): void
    {
        $order = $this->place('2026-07-10 15:30', [new RequestedLine($this->sticker, null, 1)]);
        $this->place('2026-07-11 11:00', [new RequestedLine($this->sticker, null, 2)]);

        $list = self::getContainer()->get(ListOrdersHandler::class);
        self::assertCount(2, $list($this->eventId));
        self::assertSame(800, $list()[0]->total, 'most recent first');
        self::assertSame([], $list((string) new Ulid()));

        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        self::assertCount(1, $list());
    }

    public function testOrdersOfTheSameDateComeLastCreatedFirst(): void
    {
        $first = (string) $this->place('2026-07-10 15:30', [new RequestedLine($this->sticker, null, 1)])->id();
        $second = (string) $this->place('2026-07-10 15:30', [new RequestedLine($this->sticker, null, 1)])->id();
        $third = (string) $this->place('2026-07-10 15:30', [new RequestedLine($this->sticker, null, 1)])->id();

        self::assertSame([$third, $second, $first], array_column(self::getContainer()->get(ListOrdersHandler::class)(), 'id'));
        self::assertSame([$third, $second], array_column(self::getContainer()->get(ListMergeCandidatesHandler::class)($first), 'id'));
    }

    public function testEventCannotBeRescheduledAwayFromItsOrders(): void
    {
        $this->place('2026-07-12 18:00', [new RequestedLine($this->sticker, null, 1)]);

        $this->expectException(OrdersOutsidePeriod::class);
        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($this->eventId, 'Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-11')));
    }

    /**
     * @param list<RequestedLine> $lines
     */
    private function place(string $localTime, array $lines): \App\Order\Domain\Order
    {
        return self::getContainer()->get(PlaceOrderHandler::class)(
            new PlaceOrder(new \DateTimeImmutable($localTime, new \DateTimeZone('Europe/Paris')), $lines),
        );
    }
}
