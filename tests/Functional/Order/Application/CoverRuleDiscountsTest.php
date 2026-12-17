<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Domain\EventRepository;
use App\Identity\Domain\User;
use App\Order\Application\CoverRuleDiscounts\CoverRuleDiscountsHandler;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Ulid;

final class CoverRuleDiscountsTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private User $member;
    private Ulid $orderId;
    private Ulid $eventId;
    private Ulid $ruleId;

    protected function setUp(): void
    {
        $this->member = self::actAsMemberOf();
        $eventId = self::getContainer()->get(ScheduleEventHandler::class)(
            new ScheduleEvent('Geek Days', 'Lille', new \DateTimeImmutable('2026-11-21'), new \DateTimeImmutable('2026-11-22')),
        );
        $this->eventId = $eventId;
        $print = Ulid::fromString(self::createProduct('Print Fox', 500, 51));
        $sticker = Ulid::fromString(self::createProduct('Sticker Fox', 300, 18));
        $rule = self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('3 Stickers', 800, DiscountRules::product((string) $sticker, 3)));
        $this->ruleId = $rule;

        $products = self::getContainer()->get(ProductRepository::class);
        $event = self::getContainer()->get(EventRepository::class)->get($eventId);
        $order = Order::place('CMD-1', $event->workspace(), new EventReference($event->id(), $event->name(), $event->period()), BusinessTime::at('2026-11-21 15:00'), new Basket([
            new OrderedItem($products->get($print)->sellable(null), 1),
            new OrderedItem($products->get($sticker)->sellable(null), 3),
        ], [new AppliedDiscount('3 Stickers', Money::cents(100), $rule)]), null, []);
        self::getContainer()->get(OrderRepository::class)->add($order);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->orderId = $order->id();
        self::assertSame([36, 64], $this->lineDiscounts());
    }

    public function testARuleDiscountRecordedWithoutItsUnitsIsSharedOnlyBetweenTheLinesItCovers(): void
    {
        self::assertSame(1, self::getContainer()->get(CoverRuleDiscountsHandler::class)());

        self::assertSame([0, 100], $this->lineDiscounts());
        self::assertSame(0, self::getContainer()->get(CoverRuleDiscountsHandler::class)());
    }

    public function testTheCommandCoversTheRuleDiscountsOfTheWorkspaceOfTheGivenUser(): void
    {
        self::getContainer()->get('security.token_storage')->setToken(null);
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:orders:cover-rule-discounts'));

        self::assertSame(0, $tester->execute(['email' => $this->member->email()]));
        self::assertStringContainsString('1', $tester->getDisplay());
        self::actAs($this->member);
        self::assertSame([0, 100], $this->lineDiscounts());
    }

    public function testRuleDiscountLookupHandlesJsonWhitespaceAndScopesOrdersToTheWorkspace(): void
    {
        self::actAsMemberOf('Autre atelier');
        $otherEventId = self::getContainer()->get(ScheduleEventHandler::class)(
            new ScheduleEvent('Autre salon', 'Lyon', new \DateTimeImmutable('2026-11-21'), new \DateTimeImmutable('2026-11-22')),
        );
        $otherProduct = Ulid::fromString(self::createProduct('Autre impression', 500, 51));
        $otherEvent = self::getContainer()->get(EventRepository::class)->get($otherEventId);
        $otherOrder = Order::place('CMD-OTHER', $otherEvent->workspace(), new EventReference($otherEvent->id(), $otherEvent->name(), $otherEvent->period()), BusinessTime::at('2026-11-21 15:00'), new Basket([
            new OrderedItem(self::getContainer()->get(ProductRepository::class)->get($otherProduct)->sellable(null), 1),
        ], [new AppliedDiscount('Remise', Money::cents(100), $this->ruleId)]), null, []);
        self::getContainer()->get(OrderRepository::class)->add($otherOrder);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::actAs($this->member);
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement(
            'UPDATE "order" SET applied_discounts = :discounts WHERE id = :id',
            [
                'discounts' => json_encode([
                    ['label' => 'Remise', 'amount' => 50, 'ruleId' => (string) $this->ruleId],
                    ['label' => 'Remise bis', 'amount' => 50, 'ruleId' => (string) $this->ruleId],
                ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
                'id' => $this->orderId->toRfc4122(),
            ],
        );

        self::assertSame(
            [(string) $this->orderId],
            array_map(static fn (Order $order): string => (string) $order->id(), self::getContainer()->get(OrderRepository::class)->withRuleDiscounts()),
        );
    }

    public function testOnlyTheOrdersThatAwaitTheirCoversAreLoaded(): void
    {
        $covers = [['productId' => (string) new Ulid(), 'variant' => null, 'quantity' => 3]];
        $ids = [
            $this->orderId,
            $this->placeOrder('CMD-AWAITING', [['label' => 'Remise', 'amount' => 100, 'ruleId' => (string) $this->ruleId, 'covers' => []]]),
            $this->placeOrder('CMD-PARTLY', [['label' => 'Remise', 'amount' => 100, 'ruleId' => (string) $this->ruleId, 'covers' => $covers], ['label' => 'Bis', 'amount' => 100, 'ruleId' => (string) $this->ruleId]]),
            $this->placeOrder('CMD-COVERED', [['label' => 'Remise', 'amount' => 100, 'ruleId' => (string) $this->ruleId, 'covers' => $covers]]),
            $this->placeOrder('CMD-MANUAL', [['label' => 'Geste', 'amount' => 100, 'ruleId' => (string) $this->ruleId, 'manual' => ['kind' => 'percentOff', 'value' => 10]]]),
            $this->placeOrder('CMD-NO-RULE', [['label' => 'Geste', 'amount' => 100, 'ruleId' => null, 'manual' => ['kind' => 'percentOff', 'value' => 10]]]),
            $this->placeOrder('CMD-NONE', []),
        ];
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $repository = self::getContainer()->get(OrderRepository::class);
        $expected = array_map(
            static fn (Order $order): string => (string) $order->id(),
            array_filter($repository->getMany($ids), static fn (Order $order): bool => array_any($order->appliedDiscounts(), static fn (AppliedDiscount $discount): bool => $discount->awaitsItsCovers())),
        );
        $entityManager->clear();

        $loaded = array_map(static fn (Order $order): string => (string) $order->id(), $repository->withRuleDiscounts());

        self::assertCount(3, $expected);
        self::assertEqualsCanonicalizing($expected, $loaded);
    }

    public function testTheQueriesOfCoveringDoNotGrowWithTheOrdersAlreadyCovered(): void
    {
        $covers = [['productId' => (string) new Ulid(), 'variant' => null, 'quantity' => 3]];
        $this->placeOrder('CMD-COVERED-0', [['label' => 'Remise', 'amount' => 100, 'ruleId' => (string) $this->ruleId, 'covers' => $covers]]);
        self::getContainer()->get(CoverRuleDiscountsHandler::class)();
        $few = $this->queriesOfCovering();

        foreach (range(1, 4) as $i) {
            $this->placeOrder('CMD-COVERED-'.$i, [['label' => 'Remise', 'amount' => 100, 'ruleId' => (string) $this->ruleId, 'covers' => $covers]]);
        }
        $many = $this->queriesOfCovering();

        self::assertGreaterThan(0, $few);
        self::assertSame($few, $many);
    }

    /**
     * @param list<array<string, mixed>> $discounts
     */
    private function placeOrder(string $reference, array $discounts): Ulid
    {
        $event = self::getContainer()->get(EventRepository::class)->get($this->eventId);
        $product = Ulid::fromString(self::createProduct('Print '.$reference, 500, 51));
        $order = Order::place($reference, $event->workspace(), new EventReference($event->id(), $event->name(), $event->period()), BusinessTime::at('2026-11-21 15:00'), new Basket([
            new OrderedItem(self::getContainer()->get(ProductRepository::class)->get($product)->sellable(null), 1),
        ], []), null, []);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::getContainer()->get(OrderRepository::class)->add($order);
        $entityManager->flush();
        $entityManager->getConnection()->executeStatement(
            'UPDATE "order" SET applied_discounts = :discounts WHERE id = :id',
            ['discounts' => json_encode($discounts, JSON_THROW_ON_ERROR), 'id' => $order->id()->toRfc4122()],
        );

        return $order->id();
    }

    private function queriesOfCovering(): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $holder->reset();
        self::getContainer()->get(CoverRuleDiscountsHandler::class)();

        return \count($holder->getData()['default'] ?? []);
    }

    /**
     * @return list<int>
     */
    private function lineDiscounts(): array
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $lines = self::getContainer()->get(OrderRepository::class)->get($this->orderId)->lines();
        usort($lines, static fn ($a, $b): int => $a->productName() <=> $b->productName());

        return array_map(static fn ($line): int => $line->discount()->amount(), $lines);
    }
}
