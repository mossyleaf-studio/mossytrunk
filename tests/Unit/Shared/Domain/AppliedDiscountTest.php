<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class AppliedDiscountTest extends TestCase
{
    public function testOnlyARuleDiscountWithoutCoversAwaitsThem(): void
    {
        $rule = new Ulid();
        $covers = [new CoveredUnits(new Ulid(), null, 1)];

        self::assertTrue(new AppliedDiscount('Pack', Money::cents(100), $rule)->awaitsItsCovers());
        self::assertFalse(new AppliedDiscount('Imported', Money::cents(100))->awaitsItsCovers());
        self::assertFalse(new AppliedDiscount('Manual', Money::cents(100), $rule, DiscountAction::amountOff(Money::cents(100)))->awaitsItsCovers());
        self::assertFalse(new AppliedDiscount('Pack', Money::cents(100), $rule, null, $covers)->awaitsItsCovers());
    }

    public function testADiscountTakesTheCoversOfTheCalculatedDiscountOfItsRule(): void
    {
        $rule = new Ulid();
        $covers = [new CoveredUnits(new Ulid(), 'Rose', 2)];
        $calculated = [
            new AppliedDiscount('Manual', Money::cents(50)),
            new AppliedDiscount('Other', Money::cents(70), new Ulid(), null, [new CoveredUnits(new Ulid(), null, 9)]),
            new AppliedDiscount('Pack', Money::cents(100), $rule, null, $covers),
        ];

        $covered = new AppliedDiscount('Pack', Money::cents(100), $rule)->coveredAs($calculated);

        self::assertSame($covers, $covered->covers);
        self::assertNull($covered->manualAction);
    }

    public function testADiscountThatHasItsCoversKeepsThem(): void
    {
        $rule = new Ulid();
        $own = [new CoveredUnits(new Ulid(), null, 1)];
        $discount = new AppliedDiscount('Pack', Money::cents(100), $rule, null, $own);

        $covered = $discount->coveredAs([new AppliedDiscount('Pack', Money::cents(100), $rule, null, [new CoveredUnits(new Ulid(), null, 5)])]);

        self::assertSame($own, $covered->covers);
    }

    public function testAManualDiscountDoesNotTakeTheCoversOfARuleDiscount(): void
    {
        $rule = new Ulid();
        $manual = new AppliedDiscount('Pack', Money::cents(100), $rule, DiscountAction::amountOff(Money::cents(100)));

        $covered = $manual->coveredAs([new AppliedDiscount('Pack', Money::cents(100), $rule, null, [new CoveredUnits(new Ulid(), null, 5)])]);

        self::assertSame([[], true], [$covered->covers, $covered->isManual()]);
    }

    public function testManualDiscountsAreSettledOnWhatTheOtherDiscountsLeave(): void
    {
        $rule = new AppliedDiscount('Pack', Money::cents(1_000), new Ulid());
        $tenPercent = new AppliedDiscount('Friend', Money::zero(), null, DiscountAction::percentOff(1_000));
        $tooMuch = new AppliedDiscount('Gift', Money::zero(), null, DiscountAction::amountOff(Money::cents(5_000)));

        $settled = AppliedDiscount::settle([$tenPercent, $rule, $tooMuch], Money::cents(5_000));

        self::assertSame([400, 1_000, 3_600], array_map(static fn (AppliedDiscount $discount): int => $discount->amount->amount(), $settled));
        self::assertSame(5_000, AppliedDiscount::total([$rule, new AppliedDiscount('x', Money::cents(4_000))])->amount());
    }

    public function testADiscountIsStoredWithItsManualActionAndItsCovers(): void
    {
        $rule = '01J00000000000000000000000';
        $product = '01J00000000000000000000001';
        $shown = ['label' => 'Pack', 'amount' => 100, 'ruleId' => $rule, 'manual' => ['kind' => 'percentOff', 'value' => 500]];
        $stored = [...$shown, 'covers' => [['productId' => $product, 'variant' => 'Rose', 'quantity' => 2]]];

        $discount = new AppliedDiscount('Pack', Money::cents(100), Ulid::fromString($rule), DiscountAction::percentOff(500), [new CoveredUnits(Ulid::fromString($product), 'Rose', 2)]);

        self::assertSame($shown, $discount->toArray());
        self::assertSame($stored, $discount->stored());
        self::assertSame($stored, AppliedDiscount::fromArray($stored)->stored());
    }

    public function testADiscountWithoutManualActionNorCoversIsStoredWithoutThem(): void
    {
        $discount = new AppliedDiscount('Imported', Money::cents(100));

        self::assertSame(['label' => 'Imported', 'amount' => 100, 'ruleId' => null], $discount->stored());
    }

    public function testTwoDiscountsAreTheSameWhenEveryFieldIsEqualByValue(): void
    {
        $rule = Ulid::generate();
        $product = Ulid::generate();
        $build = static fn (): AppliedDiscount => new AppliedDiscount('Pack', Money::cents(100), Ulid::fromString($rule), DiscountAction::percentOff(500), [new CoveredUnits(Ulid::fromString($product), 'Rose', 2)]);

        self::assertTrue($build()->sameAs($build()));
    }

    #[DataProvider('differences')]
    public function testTwoDiscountsDifferingInOneFieldAreNotTheSame(AppliedDiscount $other): void
    {
        $rule = Ulid::fromString('01J00000000000000000000000');
        $product = Ulid::fromString('01J00000000000000000000001');
        $discount = new AppliedDiscount('Pack', Money::cents(100), $rule, DiscountAction::percentOff(500), [new CoveredUnits($product, 'Rose', 2)]);

        self::assertFalse($discount->sameAs($other));
    }

    /**
     * @return iterable<string, array{AppliedDiscount}>
     */
    public static function differences(): iterable
    {
        $rule = Ulid::fromString('01J00000000000000000000000');
        $product = Ulid::fromString('01J00000000000000000000001');
        $action = DiscountAction::percentOff(500);
        $covers = [new CoveredUnits($product, 'Rose', 2)];

        yield 'label' => [new AppliedDiscount('Other', Money::cents(100), $rule, $action, $covers)];
        yield 'amount' => [new AppliedDiscount('Pack', Money::cents(101), $rule, $action, $covers)];
        yield 'rule' => [new AppliedDiscount('Pack', Money::cents(100), Ulid::fromString('01J00000000000000000000002'), $action, $covers)];
        yield 'no rule' => [new AppliedDiscount('Pack', Money::cents(100), null, $action, $covers)];
        yield 'manual action' => [new AppliedDiscount('Pack', Money::cents(100), $rule, DiscountAction::percentOff(600), $covers)];
        yield 'not manual' => [new AppliedDiscount('Pack', Money::cents(100), $rule, null, $covers)];
        yield 'covered quantity' => [new AppliedDiscount('Pack', Money::cents(100), $rule, $action, [new CoveredUnits($product, 'Rose', 3)])];
        yield 'covered variant' => [new AppliedDiscount('Pack', Money::cents(100), $rule, $action, [new CoveredUnits($product, 'Lilas', 2)])];
        yield 'no covers' => [new AppliedDiscount('Pack', Money::cents(100), $rule, $action)];
    }
}
