<?php

declare(strict_types=1);

namespace App\Tests\Unit\Discount\Domain;

use App\Design\Domain\DesignCollection;
use App\Discount\Application\DiscountTargets;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\DiscountCondition;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountStatus;
use App\Discount\Domain\DiscountTrigger;
use App\Discount\Domain\Exception\ConditionQuantityTooSmall;
use App\Discount\Domain\Exception\ConditionWithoutTarget;
use App\Discount\Domain\Exception\DiscountExpired;
use App\Discount\Domain\Exception\DiscountNotRunning;
use App\Discount\Domain\Exception\DiscountNotValidOn;
use App\Discount\Domain\Exception\DiscountStartedToday;
use App\Discount\Domain\Exception\DuplicateConditionTarget;
use App\Discount\Domain\Exception\EmptyDiscountName;
use App\Discount\Domain\Exception\NoDiscountCondition;
use App\Discount\Domain\Exception\NotAManualDiscount;
use App\Discount\Domain\Exception\OnlyEligibleCollection;
use App\Discount\Domain\Exception\OnlyEligibleProduct;
use App\Discount\Domain\Exception\OnlyEligibleType;
use App\Discount\Domain\Exception\ValidityEndsBeforeStart;
use App\Discount\Domain\ValidityPeriod;
use App\Product\Domain\Exception\UnknownTypeVariant;
use App\Product\Domain\Exception\UnknownVariant;
use App\Product\Domain\Product;
use App\Product\Domain\ProductType;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class DiscountRuleTest extends TestCase
{
    private ProductType $print;
    private Product $sticker;
    private Product $holo;

    /** @var list<Product|ProductType|DesignCollection> */
    private array $subjects = [];

    protected function setUp(): void
    {
        $this->print = $this->known(ProductType::create(TestWorkspace::get(), 'Print', 'PRI'));
        $this->sticker = $this->known(Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get()));
        $this->holo = $this->known(Product::create(TestWorkspace::get(), 'HOLO', 'Holo', Money::cents(600), TestProductType::get(), TestMoment::get()));
    }

    public function testConditionsDescribeTheirTarget(): void
    {
        $rule = $this->rule([DiscountTargets::on(2, $this->print), DiscountTargets::on(1, $this->sticker)]);

        self::assertSame(
            [['type', 'Print', 2], ['product', 'Sticker', 1]],
            array_map(fn (DiscountCondition $c): array => [$c->targets()[0]->kind(), $this->nameOf($c), $c->quantity()], $rule->conditions()),
        );
    }

    public function testAManualRuleHasNoConditionAndIsLeftAloneWhenTheCatalogueChanges(): void
    {
        $rule = DiscountRule::create(TestWorkspace::get(), 'Cadeau', [DiscountTargets::on(1, $this->sticker)], DiscountAction::percentOff(10_000), null, DiscountTrigger::Manual);

        $rule->withdrawProduct($this->sticker->id(), $this->sticker->displayName());
        $rule->withdrawType($this->print->id(), $this->print->name());
        $rule->replaceProduct($this->sticker->id(), $this->sticker->displayName(), null, $this->holo->id(), null, $this->holo->variants());
        $eevee = DesignCollection::start(TestWorkspace::get(), 'Eevee');
        $rule->withdrawCollection($eevee->id(), $eevee->name());

        self::assertTrue($rule->isManual());
        self::assertSame([], $rule->conditions());
        self::assertFalse($rule->appliesAutomaticallyOn(new \DateTimeImmutable('2026-07-10')));
    }

    public function testNeedsANameAndAtLeastOneCondition(): void
    {
        $this->expectException(NoDiscountCondition::class);

        $this->rule([]);
    }

    public function testNameIsRequired(): void
    {
        $this->expectException(EmptyDiscountName::class);

        DiscountRule::create(TestWorkspace::get(), '  ', [DiscountTargets::on(1, $this->sticker)], DiscountAction::amountOff(Money::cents(100)));
    }

    public function testConditionQuantityIsAtLeastOne(): void
    {
        $this->expectException(ConditionQuantityTooSmall::class);

        $this->rule([DiscountTargets::on(0, $this->sticker)]);
    }

    public function testATargetAppearsInOneConditionOnly(): void
    {
        $this->expectExceptionObject(new DuplicateConditionTarget('Print'));

        $this->rule([DiscountTargets::on(1, $this->print), DiscountTargets::on(2, $this->print)]);
    }

    public function testValidityEndCannotPrecedeItsStart(): void
    {
        $this->expectException(ValidityEndsBeforeStart::class);

        ValidityPeriod::between(new \DateTimeImmutable('2026-07-10'), new \DateTimeImmutable('2026-07-09'));
    }

    public function testAppliesWithinItsPeriod(): void
    {
        $rule = $this->summer(new \DateTimeImmutable('2026-07-01'), null);

        self::assertFalse($rule->appliesOn(new \DateTimeImmutable('2026-06-30 12:00')));
        self::assertTrue($rule->appliesOn(new \DateTimeImmutable('2027-01-01 12:00')));
    }

    public function testStatusFollowsTheDates(): void
    {
        $rule = $this->summer(new \DateTimeImmutable('2026-07-01'), new \DateTimeImmutable('2026-07-31'));

        self::assertSame(DiscountStatus::Upcoming, $rule->statusOn(new \DateTimeImmutable('2026-06-30 12:00')));
        self::assertSame(DiscountStatus::Running, $rule->statusOn(new \DateTimeImmutable('2026-07-31 23:00', new \DateTimeZone('Europe/Paris'))));
        self::assertSame(DiscountStatus::Expired, $rule->statusOn(new \DateTimeImmutable('2026-08-01 12:00')));
    }

    public function testStoppingARunningDiscountEndsItYesterday(): void
    {
        $rule = $this->summer(new \DateTimeImmutable('2026-07-01'), null);

        $rule->stopBefore(new \DateTimeImmutable('2026-09-29 12:00'));

        self::assertSame('2026-09-28', $rule->validity()->end()?->format('Y-m-d'));
        self::assertSame(DiscountStatus::Expired, $rule->statusOn(new \DateTimeImmutable('2026-09-29 12:00')));
    }

    public function testADiscountStartedTodayCannotBeStopped(): void
    {
        $rule = $this->summer(new \DateTimeImmutable('2026-09-29'), null);

        $this->expectException(DiscountStartedToday::class);

        $rule->stopBefore(new \DateTimeImmutable('2026-09-29 12:00'));
    }

    public function testStartingAnUpcomingDiscountMovesItsStartToToday(): void
    {
        $rule = $this->summer(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-31'));

        $rule->startOn(new \DateTimeImmutable('2026-09-29 12:00'));

        self::assertSame(['2026-09-29', '2026-12-31'], [$rule->validity()->start()?->format('Y-m-d'), $rule->validity()->end()?->format('Y-m-d')]);
    }

    public function testAnExpiredDiscountCannotBeStartedAgain(): void
    {
        $rule = $this->summer(new \DateTimeImmutable('2026-07-01'), new \DateTimeImmutable('2026-07-31'));

        $this->expectException(DiscountExpired::class);

        $rule->startOn(new \DateTimeImmutable('2026-09-29 12:00'));
    }

    public function testARuleThatIsNotYetOrNoLongerRunningCannotBeStopped(): void
    {
        foreach ([['2026-12-01', '2026-12-31'], ['2026-07-01', '2026-07-31']] as [$start, $end]) {
            $rule = $this->summer(new \DateTimeImmutable($start), new \DateTimeImmutable($end));

            try {
                $rule->stopBefore(new \DateTimeImmutable('2026-09-29 12:00'));
                self::fail('Only a running discount is stopped.');
            } catch (DiscountNotRunning) {
            }

            self::assertSame($end, $rule->validity()->end()?->format('Y-m-d'));
        }
    }

    public function testStartingARunningDiscountKeepsItsDates(): void
    {
        $rule = $this->summer(new \DateTimeImmutable('2026-07-01'), new \DateTimeImmutable('2026-07-31'));

        $rule->startOn(new \DateTimeImmutable('2026-07-15 12:00'));

        self::assertSame(['2026-07-01', '2026-07-31'], [$rule->validity()->start()?->format('Y-m-d'), $rule->validity()->end()?->format('Y-m-d')]);
    }

    public function testBothDaysOfThePeriodAreIncluded(): void
    {
        $rule = $this->summer(new \DateTimeImmutable('2026-07-01'), new \DateTimeImmutable('2026-07-31'));
        $paris = new \DateTimeZone('Europe/Paris');

        self::assertSame(
            [false, true, true, false],
            array_map(static fn (string $moment): bool => $rule->appliesOn(new \DateTimeImmutable($moment, $paris)), ['2026-06-30 23:59', '2026-07-01 00:00', '2026-07-31 23:59', '2026-08-01 00:00']),
        );
    }

    public function testAManualRuleIsGrantedWithinItsPeriodOnly(): void
    {
        $rule = DiscountRule::create(TestWorkspace::get(), 'Cadeau', [], DiscountAction::percentOff(10_000), ValidityPeriod::between(new \DateTimeImmutable('2026-07-01'), new \DateTimeImmutable('2026-07-31')), DiscountTrigger::Manual);
        self::assertSame('Cadeau', $rule->grantOn(new \DateTimeImmutable('2026-07-10 12:00'))->label);
        $late = new \DateTimeImmutable('2026-08-01 12:00');

        $this->expectExceptionObject(new DiscountNotValidOn('Cadeau', $late));

        $rule->grantOn($late);
    }

    public function testAnAutomaticRuleIsNeverGrantedByHand(): void
    {
        $this->expectExceptionObject(new NotAManualDiscount('Été'));

        $this->summer(null, null)->grantOn(new \DateTimeImmutable('2026-07-10 12:00'));
    }

    private function summer(?\DateTimeImmutable $start, ?\DateTimeImmutable $end): DiscountRule
    {
        return DiscountRule::create(TestWorkspace::get(), 'Été', [DiscountTargets::on(1, $this->sticker)], DiscountAction::amountOff(Money::cents(100)), ValidityPeriod::between($start, $end));
    }

    public function testAReplacedProductIsRetargetedOrMergedWithTheTarget(): void
    {
        $other = $this->known(Product::create(TestWorkspace::get(), 'OTH', 'Autre', Money::cents(400), TestProductType::get(), TestMoment::get()));
        $retargeted = $this->rule([DiscountTargets::on(2, $this->sticker)]);
        $merged = $this->rule([DiscountTargets::on(2, $this->sticker), DiscountTargets::on(1, $this->holo)]);

        $retargeted->replaceProduct($this->sticker->id(), $this->sticker->displayName(), null, $other->id(), null, $other->variants());
        $merged->replaceProduct($this->sticker->id(), $this->sticker->displayName(), null, $this->holo->id(), null, $this->holo->variants());

        self::assertSame([['Autre', 2]], $this->targets($retargeted));
        self::assertSame([['Holo', 3]], $this->targets($merged));
    }

    public function testAProductCanBeWithdrawnUnlessItIsTheOnlyCondition(): void
    {
        $both = $this->rule([DiscountTargets::on(1, $this->sticker), DiscountTargets::on(1, $this->holo)]);
        $both->withdrawProduct($this->holo->id(), $this->holo->displayName());
        self::assertSame([['Sticker', 1]], $this->targets($both));

        $this->expectException(OnlyEligibleProduct::class);
        $both->withdrawProduct($this->sticker->id(), $this->sticker->displayName());
    }

    public function testConditionsCanTargetAVariantOfATypeOrOfAProduct(): void
    {
        $forest = $this->print('Forêt', ['A4', 'A3']);

        $rule = $this->rule([DiscountTargets::on(1, $this->print, 'a3'), DiscountTargets::on(2, $forest, ' a4 '), DiscountTargets::on(1, $this->print)]);

        self::assertSame(
            [['type', 'Print · A3', 'A3', 1], ['product', 'Print Forêt · A4', 'A4', 2], ['type', 'Print', null, 1]],
            array_map(fn (DiscountCondition $c): array => [$c->targets()[0]->kind(), $this->nameOf($c), $c->targets()[0]->variant(), $c->quantity()], $rule->conditions()),
        );
    }

    public function testConditionsFromTheMostToTheLeastSpecific(): void
    {
        $forest = $this->print('Forêt', ['A3']);

        $rule = $this->rule([DiscountTargets::on(1, $this->print), DiscountTargets::on(1, $this->print, 'A3'), DiscountTargets::on(1, $forest), DiscountTargets::on(1, $forest, 'A3')]);

        self::assertSame(
            [['Print Forêt · A3', 4], ['Print Forêt', 3], ['Print · A3', 1], ['Print', 0]],
            array_map(fn (DiscountCondition $c): array => [$this->nameOf($c), $c->specificity()], $rule->conditionsMostSpecificFirst()),
        );
    }

    public function testAConditionVariantMustBeOneOfTheType(): void
    {
        $this->print('Forêt', ['A3']);

        DomainExceptions::assertThrown(new UnknownTypeVariant('Print', 'A5'), fn () => $this->rule([DiscountTargets::on(1, $this->print, 'A5')]));
    }

    public function testAConditionVariantMustBeOneOfTheProduct(): void
    {
        $this->print('Rivière', ['A3']);
        $forest = $this->print('Forêt', ['A4']);

        DomainExceptions::assertThrown(new UnknownVariant('Print Forêt', 'A3'), fn () => $this->rule([DiscountTargets::on(1, $forest, 'A3')]));
    }

    public function testATargetWithTheSameVariantAppearsInOneConditionOnly(): void
    {
        $forest = $this->print('Forêt', ['A4', 'A3']);
        $this->rule([DiscountTargets::on(1, $forest), DiscountTargets::on(1, $forest, 'A3'), DiscountTargets::on(1, $forest, 'A4'), DiscountTargets::on(1, $this->print, 'A3')]);

        DomainExceptions::assertThrown(new DuplicateConditionTarget('Print Forêt · A3'), fn () => $this->rule([DiscountTargets::on(1, $forest, 'A3'), DiscountTargets::on(2, $forest, 'a3')]));
        DomainExceptions::assertThrown(new DuplicateConditionTarget('Print · A3'), fn () => $this->rule([DiscountTargets::on(1, $this->print, 'A3'), DiscountTargets::on(2, $this->print, 'a3')]));
    }

    public function testConditionsOnAMovedVariantFollowItAndOthersFollowWhenTheTargetHasTheirVariant(): void
    {
        $old = $this->print('Vieux', ['A4', 'A3', 'A5']);
        $forest = $this->print('Forêt', ['a3', 'Carré']);
        $rule = $this->rule([DiscountTargets::on(1, $old), DiscountTargets::on(2, $old, 'A4'), DiscountTargets::on(3, $old, 'A3'), DiscountTargets::on(4, $old, 'A5')]);

        $rule->replaceProduct($old->id(), $old->displayName(), 'A4', $forest->id(), $forest->variantNamed('Carré'), $forest->variants());

        self::assertSame([['Print Forêt · Carré', 3], ['Print Forêt · A3', 3]], $this->targets($rule));
    }

    public function testAMovedConditionMergesWithTheSameConditionOnTheTarget(): void
    {
        $old = $this->print('Vieux', ['A4']);
        $forest = $this->print('Forêt', ['A4']);
        $rule = $this->rule([DiscountTargets::on(2, $old, 'A4'), DiscountTargets::on(1, $forest, 'A4')]);

        $rule->replaceProduct($old->id(), $old->displayName(), 'A4', $forest->id(), $forest->variantNamed('A4'), $forest->variants());

        self::assertSame([['Print Forêt · A4', 3]], $this->targets($rule));
    }

    public function testARuleLeftWithoutConditionAfterAMoveIsRefused(): void
    {
        $old = $this->print('Vieux', ['A4', 'A3']);
        $forest = $this->print('Forêt', ['A5']);
        $rule = $this->rule([DiscountTargets::on(1, $old, 'A3')]);

        DomainExceptions::assertThrown(new OnlyEligibleProduct('Remise', 'Print Vieux'), static fn () => $rule->replaceProduct($old->id(), $old->displayName(), 'A4', $forest->id(), $forest->variantNamed('A5'), $forest->variants()));
    }

    public function testRenamingAVariantRenamesTheConditionsOfItsTypeOnly(): void
    {
        $forest = $this->print('Forêt', ['A3']);
        $shirts = $this->known(ProductType::create(TestWorkspace::get(), 'T-shirt', 'TSH'));
        $shirt = $this->known(Product::create(TestWorkspace::get(), 'TSH-MOU', 'Mousse', Money::cents(2_000), $shirts, TestMoment::get(), $shirts->offerVariants(['A3'])));
        $rule = $this->rule([DiscountTargets::on(1, $this->print, 'A3'), DiscountTargets::on(1, $forest, 'A3'), DiscountTargets::on(1, $shirts, 'A3'), DiscountTargets::on(1, $shirt, 'A3')]);

        $rule->renameVariant($this->print->id(), [$forest->id()], 'a3', 'Grand');

        self::assertSame(['Grand', 'Grand', 'A3', 'A3'], array_map(static fn (DiscountCondition $c): ?string => $c->targets()[0]->variant(), $rule->conditions()));
    }

    public function testARuleUsesAVariantThroughATypeOrAProductCondition(): void
    {
        $forest = $this->print('Forêt', ['A4', 'A3']);
        $shirts = $this->known(ProductType::create(TestWorkspace::get(), 'T-shirt', 'TSH'));
        $shirts->defineVariants(['A5']);
        $onType = $this->rule([DiscountTargets::on(1, $this->print, 'A3')]);
        $onProduct = $this->rule([DiscountTargets::on(1, $forest, 'A4'), DiscountTargets::on(1, $shirts, 'A5')]);
        $withoutVariant = $this->rule([DiscountTargets::on(1, $this->print), DiscountTargets::on(1, $forest)]);

        self::assertTrue($onType->usesVariant($this->print->id(), [], 'a3'));
        self::assertFalse($onType->usesVariant($this->print->id(), [$forest->id()], 'A4'));
        self::assertTrue($onProduct->usesVariant($this->print->id(), [$forest->id()], 'A4'));
        self::assertFalse($onProduct->usesVariant($this->print->id(), [$forest->id()], 'A5'));
        self::assertTrue($onProduct->usesVariant($shirts->id(), [], 'A5'));
        self::assertFalse($withoutVariant->usesVariant($this->print->id(), [$forest->id()], 'A3'));
    }

    /**
     * @param list<string> $variants
     */
    private function print(string $name, array $variants = []): Product
    {
        return $this->known(Product::create(TestWorkspace::get(), 'PRI-'.$name, $name, Money::cents(1_500), $this->print, TestMoment::get(), $this->print->offerVariants($variants)));
    }

    /**
     * @param list<ConditionSpec> $conditions
     */
    private function rule(array $conditions): DiscountRule
    {
        return DiscountRule::create(TestWorkspace::get(), 'Remise', $conditions, DiscountAction::fixedPrice(Money::cents(1_000)));
    }

    /**
     * @return list<array{string, int}>
     */
    private function targets(DiscountRule $rule): array
    {
        return array_map(fn (DiscountCondition $c): array => [$this->nameOf($c), $c->quantity()], $rule->conditions());
    }

    public function testATypeCanBeWithdrawnUnlessItIsTheOnlyCondition(): void
    {
        $both = $this->rule([DiscountTargets::on(1, $this->sticker), DiscountTargets::on(2, $this->print)]);
        $both->withdrawType($this->print->id(), $this->print->name());
        self::assertSame([['Sticker', 1]], $this->targets($both));

        $this->expectException(OnlyEligibleType::class);
        $this->rule([DiscountTargets::on(2, $this->print)])->withdrawType($this->print->id(), $this->print->name());
    }

    public function testATypeCanBeNarrowedToACollectionNextToThePlainType(): void
    {
        $eevee = $this->known(DesignCollection::start(TestWorkspace::get(), 'Eevee'));
        $rule = $this->rule([new ConditionSpec(1, [DiscountTargets::type($this->print, collection: $eevee)]), DiscountTargets::on(1, $this->print)]);

        self::assertSame([['Print · Eevee', 1], ['Print', 1]], $this->targets($rule));
        self::assertSame(1, $rule->conditions()[0]->specificity());

        $this->expectException(DuplicateConditionTarget::class);
        $this->rule([new ConditionSpec(1, [DiscountTargets::type($this->print, collection: $eevee), DiscountTargets::type($this->print, collection: $eevee)])]);
    }

    public function testACollectionCanBeWithdrawnUnlessItIsTheOnlyCondition(): void
    {
        $eevee = $this->known(DesignCollection::start(TestWorkspace::get(), 'Eevee'));
        $both = $this->rule([new ConditionSpec(1, [DiscountTargets::type($this->print, collection: $eevee), DiscountTargets::product($this->sticker)]), DiscountTargets::on(1, $this->print)]);
        $both->withdrawCollection($eevee->id(), $eevee->name());
        self::assertSame([['Sticker', 1], ['Print', 1]], $this->targets($both));

        $this->expectException(OnlyEligibleCollection::class);
        $this->rule([new ConditionSpec(1, [DiscountTargets::type($this->print, collection: $eevee)])])->withdrawCollection($eevee->id(), $eevee->name());
    }

    public function testAConditionCanBeMetByAnyProductOrTypeOfItsGroup(): void
    {
        $forest = $this->print('Forêt', ['A4']);
        $rule = $this->rule([new ConditionSpec(3, [DiscountTargets::product($forest, 'A4'), DiscountTargets::product($this->sticker), DiscountTargets::type($this->print)])]);
        $condition = $rule->conditions()[0];

        self::assertSame(['Print Forêt · A4 / Sticker / Print', 3, 0], [$this->nameOf($condition), $condition->quantity(), $condition->specificity()]);
        self::assertTrue($condition->matches($this->sticker->id(), $this->sticker->type()->id(), null));
        self::assertTrue($condition->matches($forest->id(), $this->print->id(), 'A4'));
        self::assertFalse($condition->matches($this->holo->id(), $this->holo->type()->id(), null));
    }

    public function testAConditionNeedsATargetAndATargetAppearsOnceInTheRule(): void
    {
        DomainExceptions::assertThrown(new ConditionWithoutTarget(), fn () => $this->rule([new ConditionSpec(1, [])]));
        DomainExceptions::assertThrown(new DuplicateConditionTarget('Sticker'), fn () => $this->rule([new ConditionSpec(1, [DiscountTargets::product($this->sticker), DiscountTargets::product($this->sticker)])]));
        DomainExceptions::assertThrown(new DuplicateConditionTarget('Sticker'), fn () => $this->rule([DiscountTargets::on(1, $this->holo), new ConditionSpec(1, [DiscountTargets::type($this->print), DiscountTargets::product($this->sticker)]), DiscountTargets::on(1, $this->sticker)]));
    }

    public function testWithdrawingAProductShrinksItsGroupAndKeepsTheCondition(): void
    {
        $rule = $this->rule([new ConditionSpec(2, [DiscountTargets::product($this->sticker), DiscountTargets::product($this->holo)])]);

        $rule->withdrawProduct($this->holo->id(), $this->holo->displayName());

        self::assertSame([['Sticker', 2]], $this->targets($rule));
        $this->expectException(OnlyEligibleProduct::class);
        $rule->withdrawProduct($this->sticker->id(), $this->sticker->displayName());
    }

    public function testWithdrawingATypeShrinksItsGroup(): void
    {
        $rule = $this->rule([new ConditionSpec(2, [DiscountTargets::type($this->print), DiscountTargets::product($this->sticker)])]);

        $rule->withdrawType($this->print->id(), $this->print->name());

        self::assertSame([['Sticker', 2]], $this->targets($rule));
    }

    public function testAReplacedProductOfAGroupIsRetargetedOrDroppedWhenItsTargetIsAlreadyThere(): void
    {
        $other = $this->known(Product::create(TestWorkspace::get(), 'OTH', 'Autre', Money::cents(400), TestProductType::get(), TestMoment::get()));
        $retargeted = $this->rule([new ConditionSpec(2, [DiscountTargets::product($this->sticker), DiscountTargets::type($this->print)])]);
        $alreadyThere = $this->rule([new ConditionSpec(2, [DiscountTargets::product($this->sticker), DiscountTargets::product($this->holo)])]);

        $retargeted->replaceProduct($this->sticker->id(), $this->sticker->displayName(), null, $other->id(), null, $other->variants());
        $alreadyThere->replaceProduct($this->sticker->id(), $this->sticker->displayName(), null, $this->holo->id(), null, $this->holo->variants());

        self::assertSame([['Autre / Print', 2]], $this->targets($retargeted));
        self::assertSame([['Holo', 2]], $this->targets($alreadyThere));
    }

    private function nameOf(DiscountCondition $condition): string
    {
        return $condition->name(DiscountTargets::names(...$this->subjects));
    }

    /**
     * @template T of Product|ProductType|DesignCollection
     *
     * @param T $subject
     *
     * @return T
     */
    private function known(Product|ProductType|DesignCollection $subject): Product|ProductType|DesignCollection
    {
        $this->subjects[] = $subject;

        return $subject;
    }
}
