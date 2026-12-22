<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Domain;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\CommissionItem;
use App\Commission\Domain\CommissionLine;
use App\Commission\Domain\CommissionRemoval;
use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerKind;
use App\Commission\Domain\Exception\CommissionAlreadyPaid;
use App\Commission\Domain\Exception\CommissionNotPaid;
use App\Commission\Domain\Exception\CommissionWithoutLine;
use App\Commission\Domain\Exception\EmptyCommissionLineName;
use App\Commission\Domain\Exception\EmptyCommissionTitle;
use App\Commission\Domain\Exception\NegativeCommissionPrice;
use App\Commission\Domain\Exception\NonPositiveCommissionQuantity;
use App\Commission\Domain\Exception\PaidCommissionNotDeletable;
use App\Commission\Domain\Exception\PaymentInTheFuture;
use App\Shared\Domain\Money;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommissionTest extends TestCase
{
    public function testTheTotalIsTheSumOfTheLines(): void
    {
        $commission = self::commission(new CommissionItem(' Portrait ', 2, Money::cents(4_500)), new CommissionItem('Croquis offert', 1, Money::zero()), new CommissionItem('Cadre', 3, Money::cents(1_000)));

        self::assertSame(12_000, $commission->total()->amount());
        self::assertSame(['Portrait', 'Croquis offert', 'Cadre'], array_map(static fn (CommissionLine $line): string => $line->name(), $commission->lines()));
    }

    public function testEditingReplacesTheLines(): void
    {
        $commission = self::commission(new CommissionItem('Portrait', 1, Money::cents(4_500)), new CommissionItem('Cadre', 1, Money::cents(1_000)));

        $commission->describe($commission->customer(), ' Fresque ', new \DateTimeImmutable('2026-03-02'), '  ', [new CommissionItem('Fresque', 1, Money::cents(20_000))]);

        self::assertSame('Fresque', $commission->title());
        self::assertNull($commission->note());
        self::assertCount(1, $commission->lines());
        self::assertSame(20_000, $commission->total()->amount());
    }

    /**
     * @param class-string<\Throwable> $refusal
     * @param list<CommissionItem>     $items
     */
    #[DataProvider('invalidCommissions')]
    public function testAnInvalidCommissionIsRefused(string $refusal, string $title, array $items): void
    {
        $this->expectException($refusal);

        Commission::create(TestWorkspace::get(), self::customer(), $title, new \DateTimeImmutable('2026-03-01'), null, $items);
    }

    /**
     * @return iterable<string, array{class-string<\Throwable>, string, list<CommissionItem>}>
     */
    public static function invalidCommissions(): iterable
    {
        $line = new CommissionItem('Portrait', 1, Money::cents(100));

        yield 'blank title' => [EmptyCommissionTitle::class, '  ', [$line]];
        yield 'no line' => [CommissionWithoutLine::class, 'Portrait', []];
        yield 'blank line name' => [EmptyCommissionLineName::class, 'Portrait', [new CommissionItem(' ', 1, Money::cents(100))]];
        yield 'quantity of zero' => [NonPositiveCommissionQuantity::class, 'Portrait', [new CommissionItem('Portrait', 0, Money::cents(100))]];
        yield 'negative price' => [NegativeCommissionPrice::class, 'Portrait', [new CommissionItem('Portrait', 1, Money::cents(-1))]];
    }

    public function testARefusedEditChangesNothing(): void
    {
        $commission = self::commission(new CommissionItem('Portrait', 1, Money::cents(4_500)));

        try {
            $commission->describe($commission->customer(), 'Autre', new \DateTimeImmutable('2026-03-02'), null, [new CommissionItem('', 1, Money::zero())]);
            self::fail('A blank line name must be refused.');
        } catch (EmptyCommissionLineName) {
        }

        self::assertSame('Commande de Camille', $commission->title());
        self::assertSame(4_500, $commission->total()->amount());
    }

    #[DataProvider('paymentDays')]
    public function testItCanBePaidTodayOrEarlierAndTheMarkUndone(string $day): void
    {
        $commission = self::commission(new CommissionItem('Portrait', 1, Money::cents(100)));

        $commission->markPaid(new \DateTimeImmutable($day), new \DateTimeImmutable('2026-01-10 23:30 Europe/Paris'));
        self::assertSame($day, $commission->paidOn()?->format('Y-m-d'));

        $commission->undoPayment();
        self::assertFalse($commission->isPaid());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function paymentDays(): iterable
    {
        yield 'today' => ['2026-01-10'];
        yield 'the previous year' => ['2025-12-31'];
    }

    public function testAPaymentDayAfterTodayInParisIsRefused(): void
    {
        $commission = self::commission(new CommissionItem('Portrait', 1, Money::cents(100)));

        $this->expectException(PaymentInTheFuture::class);

        $commission->markPaid(new \DateTimeImmutable('2026-01-11'), new \DateTimeImmutable('2026-01-10 22:30 UTC')->modify('-1 hour'));
    }

    public function testAPaidCommissionIsNotPaidTwice(): void
    {
        $commission = self::paid();

        $this->expectException(CommissionAlreadyPaid::class);

        $commission->markPaid(new \DateTimeImmutable('2026-01-09'), new \DateTimeImmutable('2026-01-10'));
    }

    public function testAnUnpaidCommissionHasNoPaymentToUndo(): void
    {
        $this->expectException(CommissionNotPaid::class);

        self::commission(new CommissionItem('Portrait', 1, Money::cents(100)))->undoPayment();
    }

    public function testAPaidCommissionCannotBeDeleted(): void
    {
        $commissions = $this->createMock(CommissionRepository::class);
        $commissions->expects(self::never())->method('remove');

        $this->expectException(PaidCommissionNotDeletable::class);

        (new CommissionRemoval($commissions, $this->createStub(CommissionDocumentRepository::class)))->remove(self::paid());
    }

    private static function paid(): Commission
    {
        $commission = self::commission(new CommissionItem('Portrait', 1, Money::cents(100)));
        $commission->markPaid(new \DateTimeImmutable('2026-01-09'), new \DateTimeImmutable('2026-01-10'));

        return $commission;
    }

    private static function commission(CommissionItem ...$items): Commission
    {
        return Commission::create(TestWorkspace::get(), self::customer(), 'Commande de Camille', new \DateTimeImmutable('2026-03-01'), null, array_values($items));
    }

    private static function customer(): Customer
    {
        return Customer::create(TestWorkspace::get(), CustomerKind::Private, 'Camille Roux');
    }
}
