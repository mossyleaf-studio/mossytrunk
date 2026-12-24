<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountTrigger;
use App\Order\Domain\Exception\RefundedOrderLocked;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\NoChannelCharges;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\PaymentMethod;
use App\Product\Domain\Product;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\Reference;
use App\Shared\Domain\SellableItem;
use App\Stock\Domain\LotRevision;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\Recorded;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderRefundedTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(Order, Product): mixed}>
     */
    public static function lockedMutations(): iterable
    {
        yield 'settleCharge' => [static fn (Order $order) => $order->discounts()->settleCharge(Money::cents(400), 'Remise')];
        yield 'recost' => [static fn (Order $order, Product $created) => $order->recost(new ItemKey($created->id(), null), (new LotRevision(Money::cents(2_000), 100, Money::cents(1_000), 30))->newCostOf(...))];
        yield 'useSupply' => [static fn (Order $order) => $order->supplySet()->add(SellableItem::unknown('Pochette', Money::zero()), 1, Money::cents(10))];
        yield 'returnSupply' => [static fn (Order $order) => $order->supplySet()->remove(new Ulid())];
        yield 'lineToIdentify' => [static fn (Order $order) => $order->lineSet()->toIdentify($order->lines()[0]->id())];
        yield 'markLineOutsideCatalogue' => [static fn (Order $order) => $order->lineSet()->markOutsideCatalogue($order->lines()[0]->id())];
        yield 'identifyLine' => [static fn (Order $order, Product $created) => $order->lineSet()->identify($order->lines()[0]->id(), $created->sellable(null), null)];
        yield 'splitLine' => [static fn (Order $order, Product $created) => $order->discounts()->splitLine($order->lines()[0]->id(), [new OrderedItem($created->sellable(null), 1)], [], 'Remise', [])];
        yield 'grantDiscount' => [static fn (Order $order) => $order->discounts()->grant(DiscountRule::create(TestWorkspace::get(), 'Cadeau', [], DiscountAction::percentOff(1_000), null, DiscountTrigger::Manual)->grantOn(...))];
        yield 'withdrawDiscount' => [static fn (Order $order) => $order->discounts()->withdraw(new Ulid())];
        yield 'takeIn' => [static fn (Order $order) => $order->takeIn(self::imported('CMD-2', self::product()), [])];
    }

    /**
     * @param \Closure(Order, Product): mixed $mutation
     */
    #[DataProvider('lockedMutations')]
    public function testARefundedOrderRefusesWhatTheUserChangesAboutTheSale(\Closure $mutation): void
    {
        $created = self::product();
        $order = self::refunded(self::imported('CMD-1', $created));
        $figures = [$order->figures()->total()->amount(), $order->figures()->costOfGoods()->amount(), $order->figures()->suppliesCost()->amount()];

        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-1'), fn () => $mutation($order, $created));

        self::assertSame($figures, [$order->figures()->total()->amount(), $order->figures()->costOfGoods()->amount(), $order->figures()->suppliesCost()->amount()]);
    }

    public function testAnOrderRefusesToTakeInARefundedOrder(): void
    {
        $order = self::imported('CMD-1', self::product());
        $refunded = self::refunded(self::imported('CMD-2', self::product()));

        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-2'), fn () => $order->takeIn($refunded, []));
    }

    public function testARefundedOrderStillTakesItsPostage(): void
    {
        $order = self::refunded(self::imported('CMD-1', self::product()));

        $order->stamp(Money::cents(120));

        self::assertSame(120, $order->billing()->postage()->amount());
        self::assertSame(120, $order->figures()->channelCosts()->amount());
    }

    public function testARefundedOrderStillReceivesTheCostsThatArriveLater(): void
    {
        $created = self::product();
        $order = self::refunded(self::imported('CMD-1', $created));

        self::assertSame(1, $order->lineSet()->fillMissingCosts(new ItemKey($created->id(), null), Money::cents(80)));

        self::assertSame(160, $order->figures()->costOfGoods()->amount());
    }

    public function testARefundedOrderStillSettlesTheFeeTheServiceCharged(): void
    {
        $order = self::refunded(self::imported('CMD-1', self::product()));

        $order->settleSaleFee('sumup', 'CMD-1', Money::cents(30), CostLabel::of('Frais SumUp'));

        self::assertSame(30, $order->importedSet()->fees()?->amount());
        self::assertSame(30, $order->figures()->channelCosts()->amount());
    }

    public function testARefundedOrderFollowsTheMoveOfAProductAndItsPriceRaise(): void
    {
        $created = self::product();
        $print = Product::create(TestWorkspace::get(), 'PRI', 'Print Bobcat', Money::cents(300), TestCategory::get(), TestMoment::get());
        $order = self::refunded(self::imported('CMD-1', $created));

        $order->discounts()->raisePrices(new ItemKey($created->id(), null), Money::cents(300), 'Remise SumUp');
        $order->discounts()->moveSales(new ItemKey($created->id(), null), $print->sellable(null));

        self::assertSame([600, 450], [$order->lines()[0]->total()->amount(), $order->figures()->total()->amount()]);
        self::assertSame($print->id()->toRfc4122(), $order->lines()[0]->productId()?->toRfc4122());
    }

    public function testARefundedOrderStillTakesTheNotesAndMarksThatChangeNoFigure(): void
    {
        $order = self::refunded(self::imported('CMD-1', self::product()));
        $total = $order->figures()->total()->amount();

        $order->annotate('Rendu au stand');
        $order->changeReference(Reference::of('CMD-9'));
        $order->lifecycle()->check(new \DateTimeImmutable('2026-07-12'));

        self::assertSame(['Rendu au stand', 'CMD-9', true, $total], [$order->note(), $order->reference(), null !== Recorded::checkedAtOf($order->lifecycle()), $order->figures()->total()->amount()]);

        $order->lifecycle()->uncheck();

        self::assertNull(Recorded::checkedAtOf($order->lifecycle()));
    }

    public function testARefundedOrderStillRecalculatesItsChargesAndCoversItsDiscounts(): void
    {
        $rule = new Ulid();
        $created = self::product();
        $order = self::refunded(self::imported('CMD-1', $created));

        $order->recomputeCharges(new NoChannelCharges());
        $changed = $order->discounts()->cover([new AppliedDiscount('Remise SumUp', Money::cents(50), $rule)]);

        self::assertSame([0, false], [$order->figures()->channelCosts()->amount(), $changed]);
    }

    private static function product(): Product
    {
        return Product::create(TestWorkspace::get(), 'BOB', 'Bobcat', Money::cents(250), TestCategory::get(), TestMoment::get());
    }

    private static function imported(string $reference, Product $product): Order
    {
        return Order::imported($reference, TestWorkspace::get(), null, null, [new OrderedItem($product->sellable(null), 2)], new ImportedReceipt('sumup', $reference, $reference, new \DateTimeImmutable('2026-07-10 15:00'), Money::cents(450), Money::zero(), PaymentMethod::Card, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);
    }

    private static function refunded(Order $order): Order
    {
        $order->refund(new \DateTimeImmutable('2026-07-11'));

        return $order;
    }
}
