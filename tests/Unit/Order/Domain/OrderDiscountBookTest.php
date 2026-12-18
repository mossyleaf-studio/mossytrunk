<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\Exception\DiscountAlreadyGranted;
use App\Order\Domain\Exception\DiscountExceedsSubtotal;
use App\Order\Domain\Exception\ManualDiscountBlocksSettlement;
use App\Order\Domain\OrderDiscountBook;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\Reference;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderDiscountBookTest extends TestCase
{
    public function testItTotalsItsDiscounts(): void
    {
        $book = new OrderDiscountBook([new AppliedDiscount('A', Money::cents(100)), new AppliedDiscount('B', Money::cents(50))]);

        self::assertSame(150, $book->total()->amount());
        self::assertSame(0, new OrderDiscountBook()->total()->amount());
    }

    public function testGrantingTheSameManualRuleTwiceIsRefused(): void
    {
        $rule = new Ulid();
        $granted = AppliedDiscount::granted('Geste', $rule, DiscountAction::amountOff(Money::cents(100)));
        $book = new OrderDiscountBook()->granting($granted, Reference::of('CMD-1'));

        self::assertSame([$granted], $book->all());
        DomainExceptions::assertThrown(new DiscountAlreadyGranted('Geste', 'CMD-1'), static fn () => $book->granting($granted, Reference::of('CMD-1')));
    }

    public function testGrantingARuleDiscountNeverClashesWithAManualOne(): void
    {
        $rule = new Ulid();
        $book = new OrderDiscountBook([new AppliedDiscount('Pack', Money::cents(100), $rule)]);

        $granted = $book->granting(AppliedDiscount::granted('Geste', $rule, DiscountAction::amountOff(Money::cents(100))), Reference::of('CMD-1'));

        self::assertCount(2, $granted->all());
    }

    public function testWithdrawingKeepsTheOthersAndRefusesAnUnknownRule(): void
    {
        $rule = new Ulid();
        $manual = AppliedDiscount::granted('Geste', $rule, DiscountAction::amountOff(Money::cents(100)));
        $other = new AppliedDiscount('Pack', Money::cents(100));
        $book = new OrderDiscountBook([$manual, $other]);

        self::assertSame([$other], $book->withdrawing($rule)->all());
        $unknown = new Ulid();
        DomainExceptions::assertThrown(new NotFound('discount', (string) $unknown), static fn () => $book->withdrawing($unknown));
    }

    public function testItRefusesDiscountsAboveTheSubtotal(): void
    {
        $book = new OrderDiscountBook([new AppliedDiscount('A', Money::cents(1_000))]);

        self::assertSame($book, $book->within(Money::cents(1_000)));
        DomainExceptions::assertThrown(new DiscountExceedsSubtotal(), static fn () => $book->within(Money::cents(999)));
    }

    public function testManualDiscountsAreSettledOnTheSubtotal(): void
    {
        $book = new OrderDiscountBook([AppliedDiscount::granted('Ami', new Ulid(), DiscountAction::percentOff(1_000))]);

        self::assertSame(500, $book->settled(Money::cents(5_000))->all()[0]->amount->amount());
    }

    public function testASettlementIsComputedFromTheSubtotalMinusTheDiscounts(): void
    {
        $book = new OrderDiscountBook([new AppliedDiscount('Remise', Money::cents(200))]);

        $settled = $book->chargedAs(Money::cents(1_000), Money::cents(700), 'Remise');

        self::assertSame([300], array_map(static fn (AppliedDiscount $discount): int => $discount->amount->amount(), $settled->all()));
    }

    public function testASettlementIsRefusedWhenAManualDiscountIsGranted(): void
    {
        $book = new OrderDiscountBook([AppliedDiscount::granted('Ami', new Ulid(), DiscountAction::percentOff(1_000))]);

        $this->expectException(ManualDiscountBlocksSettlement::class);

        $book->chargedAs(Money::cents(1_000), Money::cents(700), 'Remise');
    }

    public function testRaisingAddsToTheDiscountOfTheSameLabel(): void
    {
        $book = new OrderDiscountBook([new AppliedDiscount('Prix', Money::cents(100))]);

        self::assertSame([150], array_map(static fn (AppliedDiscount $discount): int => $discount->amount->amount(), $book->labelled('Prix', Money::cents(50))->all()));
    }

    public function testAGapIsExplainedByTheRuleDiscountsOrByTheLabel(): void
    {
        $rule = new AppliedDiscount('Pack', Money::cents(200), new Ulid());

        self::assertSame([$rule], new OrderDiscountBook()->withGap(Money::cents(200), [$rule], 'Remise')->all());
        self::assertSame(['Remise'], array_map(static fn (AppliedDiscount $discount): string => $discount->label, new OrderDiscountBook()->withGap(Money::cents(200), [], 'Remise')->all()));
    }

    public function testMergingKeepsTheDiscountsOfBothBooks(): void
    {
        $a = new AppliedDiscount('A', Money::cents(100));
        $b = new AppliedDiscount('B', Money::cents(50));

        self::assertSame([$a, $b], new OrderDiscountBook([$a])->merged(new OrderDiscountBook([$b]))->all());
    }

    public function testMovingSalesMovesTheCoversOfEveryDiscount(): void
    {
        $from = new ItemKey(new Ulid(), null);
        $to = new ItemKey(new Ulid(), null);
        $book = new OrderDiscountBook([new AppliedDiscount('Pack', Money::cents(100), new Ulid(), null, [new CoveredUnits($from->productId, null, 2)])]);

        $moved = $book->salesMoved($from, $to);

        self::assertTrue($moved->all()[0]->covers[0]->isFor($to));
    }

    public function testCoveringTakesTheCoversOfTheCalculatedDiscountsAndComparesByValue(): void
    {
        $rule = new Ulid();
        $product = new Ulid();
        $book = new OrderDiscountBook([new AppliedDiscount('Pack', Money::cents(200), $rule)]);
        $calculated = [new AppliedDiscount('Pack', Money::cents(200), $rule, null, [new CoveredUnits($product, null, 3)])];

        $covered = $book->covering($calculated);

        self::assertFalse($covered->sameAs($book));
        self::assertTrue($covered->sameAs($covered->covering($calculated)));
        self::assertTrue($book->sameAs(new OrderDiscountBook([new AppliedDiscount('Pack', Money::cents(200), Ulid::fromString((string) $rule))])));
        self::assertFalse($book->sameAs(new OrderDiscountBook()));
    }
}
