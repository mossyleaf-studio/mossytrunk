<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Infrastructure\Connector;

use App\Integration\Application\Exception\InvalidServicePayload;
use App\Integration\Application\ExternalLine;
use App\Integration\Infrastructure\Connector\SumUp\SumUpPayloadMapper;
use App\Order\Domain\PaymentMethod;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SumUpPayloadMapperTest extends TestCase
{
    public function testMapsAmountsAndOptionalCategory(): void
    {
        $sale = (new SumUpPayloadMapper())->sale([
            'transaction_code' => 'T1',
            'timestamp' => '2030-03-14T10:00:00Z',
            'amount' => 19.5,
            'tip_amount' => 0.5,
            'products' => [
                ['name' => 'Forêt', 'description' => "  A4 \n", 'price_label' => 'Prix', 'price' => 15.0, 'price_with_vat' => 15.0, 'quantity' => 1, 'category' => ['name' => 'Print']],
                ['name' => 'Mousse', 'price' => 4.0, 'quantity' => 1, 'category_name' => 'Sticker'],
                ['name' => 'Libre', 'price' => 0.5],
            ],
        ]);

        self::assertSame(['T1', 'T1'], [$sale->id, $sale->reference]);
        self::assertSame(1_900, $sale->charged->amount());
        self::assertTrue($sale->shipping->isZero());
        self::assertSame(['Print', 'Sticker', null], array_map(static fn (ExternalLine $line): ?string => $line->category, $sale->lines));
        self::assertSame(['A4', null, null], array_map(static fn (ExternalLine $line): ?string => $line->variant, $sale->lines));
        self::assertSame(['forêt', 'mousse', 'libre'], array_map(static fn (ExternalLine $line): string => $line->externalRef, $sale->lines));
        self::assertSame(50, $sale->lines[2]->unitPrice->amount());
    }

    public function testAmountsThatAFloatWouldRoundWrongAreKeptToTheCent(): void
    {
        $sale = (new SumUpPayloadMapper())->sale([
            'transaction_code' => 'T1',
            'timestamp' => '2030-03-14T10:00:00Z',
            'amount' => 1.005,
            'products' => [['name' => 'Forêt', 'price' => 2.675, 'quantity' => 1], ['name' => 'Mousse', 'price' => '8.345', 'quantity' => 1]],
        ]);

        self::assertSame(101, $sale->charged->amount());
        self::assertSame([268, 835], array_map(static fn (ExternalLine $line): int => $line->unitPrice->amount(), $sale->lines));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function requiredFields(): iterable
    {
        yield 'transaction code' => ['transaction_code'];
        yield 'timestamp' => ['timestamp'];
        yield 'amount' => ['amount'];
    }

    #[DataProvider('requiredFields')]
    public function testASaleMissingARequiredFieldIsRefused(string $field): void
    {
        $transaction = ['transaction_code' => 'T1', 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 4.0, 'products' => [['name' => 'Mousse', 'price' => 4.0, 'quantity' => 1]]];
        unset($transaction[$field]);

        $this->expectException(InvalidServicePayload::class);
        (new SumUpPayloadMapper())->sale($transaction);
    }

    public function testASaleWithABlankOrUnreadableRequiredFieldIsRefused(): void
    {
        $mapper = new SumUpPayloadMapper();
        $base = ['transaction_code' => 'T1', 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 4.0];

        foreach ([['timestamp' => ''], ['timestamp' => 'not a date'], ['timestamp' => null], ['amount' => ''], ['amount' => null], ['amount' => 'many'], ['transaction_code' => ' ']] as $broken) {
            try {
                $mapper->sale($broken + $base);
                self::fail('A sale with '.json_encode($broken).' was booked.');
            } catch (InvalidServicePayload) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testKeypadAmountsHaveNoName(): void
    {
        $sale = (new SumUpPayloadMapper())->sale([
            'transaction_code' => 'T1',
            'timestamp' => '2030-03-14T10:00:00Z',
            'amount' => 12.0,
            'products' => [['name' => 'Custom amount', 'price' => 2.0, 'quantity' => 1], ['price' => 10.0, 'quantity' => 1]],
        ]);

        self::assertSame(['', ''], array_map(static fn (ExternalLine $line): string => $line->name, $sale->lines));
    }

    public function testCashPaymentsAreToldApartFromCardOnes(): void
    {
        $mapper = new SumUpPayloadMapper();
        $payment = static fn (?string $type): ?PaymentMethod => $mapper->sale(['transaction_code' => 'T', 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 1.0] + (null === $type ? [] : ['payment_type' => $type]))->paymentMethod;

        self::assertSame(PaymentMethod::Cash, $payment('CASH'));
        self::assertSame(PaymentMethod::Card, $payment('POS'));
        self::assertNull($payment(null));
    }

    public function testOnlinePaymentsAreToldApartFromTerminalOnes(): void
    {
        $mapper = new SumUpPayloadMapper();

        self::assertTrue($mapper->paidOnline(['payment_type' => 'ECOM']));
        self::assertTrue($mapper->paidOnline(['payment_type' => " ecom\n"]));
        self::assertFalse($mapper->paidOnline(['payment_type' => 'POS']));
        self::assertFalse($mapper->paidOnline(['payment_type' => 'CASH']));
        self::assertFalse($mapper->paidOnline(['payment_type' => 'BOLETO']), 'an unknown type stays a terminal sale');
        self::assertFalse($mapper->paidOnline(['payment_type' => null]));
        self::assertFalse($mapper->paidOnline([]));
    }

    public function testKeepsTheFeeSumUpTookOnItsPayoutsAndKnowsCashCostsNothing(): void
    {
        self::assertSame(16, self::fee(['payment_type' => 'POS', 'events' => [['type' => 'PAYOUT', 'amount' => 8.84, 'fee_amount' => 0.16]]]));
        self::assertSame(30, self::fee(['payment_type' => 'POS', 'events' => [
            ['type' => 'PAYOUT', 'fee_amount' => 0.175],
            ['type' => 'PAYOUT', 'fee_amount' => 0.12],
            ['type' => 'REFUND', 'fee_amount' => 0.5],
        ]]));
        self::assertNull(self::fee(['payment_type' => 'POS']), 'not paid out yet');
        self::assertNull(self::fee(['payment_type' => 'POS', 'events' => [['type' => 'REFUND', 'fee_amount' => 0.5]]]), 'not paid out yet');
        self::assertSame(0, self::fee(['payment_type' => 'CASH']));
    }

    /**
     * @param array<string, mixed> $transaction
     */
    private static function fee(array $transaction): ?int
    {
        return (new SumUpPayloadMapper())->sale(['transaction_code' => 'T', 'timestamp' => '2030-03-14T10:00:00Z', 'amount' => 10.0] + $transaction)->fee?->amount();
    }

    public function testARecordedCardPaymentBecomesTheSaleItWasPaidAs(): void
    {
        $sale = (new SumUpPayloadMapper())->sale(self::recorded('card-payment.json'));

        self::assertSame(['TFAKE0101', 'TFAKE0101'], [$sale->id, $sale->reference]);
        self::assertSame('2026-12-12T15:03:58+00:00', $sale->placedAt->format(\DATE_ATOM));
        self::assertSame([900, 0], [$sale->charged->amount(), $sale->shipping->amount()]);
        self::assertSame(PaymentMethod::Card, $sale->paymentMethod);
        self::assertSame(16, $sale->fee?->amount());
        self::assertSame(
            [['sticker alpha', 'Sticker Alpha', 300, 1, null], ['biscuit', 'Biscuit', 300, 2, null]],
            array_map(static fn (ExternalLine $line): array => [$line->externalRef, $line->name, $line->unitPrice->amount(), $line->quantity, $line->variant], $sale->lines),
        );
    }

    public function testARecordedCashPaymentBecomesTheSaleItWasPaidAs(): void
    {
        $sale = (new SumUpPayloadMapper())->sale(self::recorded('cash-payment.json'));

        self::assertSame('TFAKE0102', $sale->id);
        self::assertSame('2026-12-12T16:49:17+00:00', $sale->placedAt->format(\DATE_ATOM));
        self::assertSame(2_000, $sale->charged->amount());
        self::assertSame(PaymentMethod::Cash, $sale->paymentMethod);
        self::assertSame(0, $sale->fee?->amount());
        self::assertSame(['Print Alpha', 'Print Beta', 'Print Gamma', 'Print Delta', 'Print Epsilon'], array_map(static fn (ExternalLine $line): string => $line->name, $sale->lines));
        self::assertSame([400, 400, 400, 400, 400], array_map(static fn (ExternalLine $line): int => $line->unitPrice->amount(), $sale->lines));
        self::assertSame([null, null, null, null, null], array_map(static fn (ExternalLine $line): ?string => $line->variant, $sale->lines), 'a blank description is no variant');
    }

    /**
     * @return array<string, mixed>
     */
    private static function recorded(string $file): array
    {
        return Json::object(Json::decode((string) file_get_contents(__DIR__.'/../../../../Fixtures/sumup/recorded/'.$file)));
    }
}
