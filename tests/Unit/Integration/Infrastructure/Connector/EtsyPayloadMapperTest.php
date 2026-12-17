<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Infrastructure\Connector;

use App\Integration\Application\Exception\InvalidServicePayload;
use App\Integration\Application\ExternalLine;
use App\Integration\Infrastructure\Connector\Etsy\EtsyFees;
use App\Integration\Infrastructure\Connector\Etsy\EtsyPayloadMapper;
use App\Order\Domain\PaymentMethod;
use App\Shared\Domain\Money;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EtsyPayloadMapperTest extends TestCase
{
    public function testAReceiptBecomesASaleChargedTheListedPricesMinusTheDiscount(): void
    {
        $sale = (new EtsyPayloadMapper())->sale([
            'receipt_id' => 42,
            'create_timestamp' => 1_893_456_000,
            'discount_amt' => ['amount' => 150, 'divisor' => 100],
            'total_shipping_cost' => ['amount' => 4_90, 'divisor' => 100],
            'transactions' => [[
                'listing_id' => 7,
                'title' => ' T-shirt Lichen ',
                'sku' => 'TSH-LICHEN',
                'quantity' => 2,
                'price' => ['amount' => 2_500, 'divisor' => 100],
                'variations' => [['formatted_name' => 'Taille', 'formatted_value' => 'M'], ['formatted_name' => 'Couleur', 'formatted_value' => 'Vert']],
            ]],
        ], Money::cents(351));

        self::assertSame(['42', 'ETSY-42'], [$sale->id, $sale->reference]);
        self::assertSame('2030-01-01T00:00:00+00:00', $sale->placedAt->format(\DATE_ATOM));
        self::assertSame([4_850, 490], [$sale->charged->amount(), $sale->shipping->amount()]);
        self::assertSame(PaymentMethod::Card, $sale->paymentMethod);
        self::assertSame(351, $sale->fee?->amount());
        self::assertNull($sale->cancelledAt);
        $line = $sale->lines[0];
        self::assertSame(['7', 'T-shirt Lichen', 'TSH-LICHEN', 'M / Vert', 2, 2_500], [$line->externalRef, $line->name, $line->sku, $line->variant, $line->quantity, $line->unitPrice->amount()]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function incompleteReceipts(): iterable
    {
        $line = ['listing_id' => 7, 'title' => 'T-shirt', 'quantity' => 1, 'price' => ['amount' => 100, 'divisor' => 100]];

        yield 'no receipt id' => [['create_timestamp' => 1_893_456_000, 'transactions' => [$line]]];
        yield 'no timestamp' => [['receipt_id' => 42, 'transactions' => [$line]]];
        yield 'unreadable timestamp' => [['receipt_id' => 42, 'create_timestamp' => 'soon', 'transactions' => [$line]]];
        yield 'a line without listing' => [['receipt_id' => 42, 'create_timestamp' => 1_893_456_000, 'transactions' => [['title' => 'T-shirt'] + $line, ['listing_id' => ''] + $line]]];
    }

    /**
     * @param array<string, mixed> $receipt
     */
    #[DataProvider('incompleteReceipts')]
    public function testAReceiptMissingARequiredFieldIsRefused(array $receipt): void
    {
        $this->expectException(InvalidServicePayload::class);
        (new EtsyPayloadMapper())->sale($receipt);
    }

    public function testTheCreatedTimestampSpellingIsAccepted(): void
    {
        $sale = (new EtsyPayloadMapper())->sale(['receipt_id' => 42, 'created_timestamp' => 1_893_456_000, 'transactions' => []]);

        self::assertSame('2030-01-01T00:00:00+00:00', $sale->placedAt->format(\DATE_ATOM));
    }

    public function testACanceledReceiptIsCancelledWhenEtsyLastUpdatedIt(): void
    {
        $sale = (new EtsyPayloadMapper())->sale(['receipt_id' => 42, 'status' => 'Canceled', 'create_timestamp' => 1_893_456_000, 'update_timestamp' => 1_893_542_400, 'transactions' => []]);

        self::assertSame('2030-01-02T00:00:00+00:00', $sale->cancelledAt?->format(\DATE_ATOM));
    }

    public function testARecordedPaidReceiptBecomesTheSaleEtsyCharged(): void
    {
        $recording = self::recorded('paid-receipt.json');
        $receipt = Json::object($recording, 'receipt');
        $fees = new EtsyFees([$receipt], Json::objects($recording, 'ledger_entries'), Json::objects($recording, 'payments'));

        $sale = (new EtsyPayloadMapper())->sale($receipt, $fees->of('3200000001'));

        self::assertSame(['3200000001', 'ETSY-3200000001'], [$sale->id, $sale->reference]);
        self::assertSame('2026-10-01T10:44:22+00:00', $sale->placedAt->format(\DATE_ATOM));
        self::assertSame([2_200, 250], [$sale->charged->amount(), $sale->shipping->amount()]);
        self::assertSame(PaymentMethod::Card, $sale->paymentMethod);
        self::assertSame(Json::int($recording, 'fee_cents'), $sale->fee?->amount());
        self::assertNull($sale->cancelledAt);
        self::assertSame(
            [
                ['1600000001', 'Product A | Collection | Tags', 600, 1, null, null],
                ['1600000002', 'Product B | Collection | Tags', 600, 1, null, null],
                ['1600000003', 'Product C | Collection | Tags', 300, 1, 'Design A', null],
                ['1600000004', 'Product D | Collection | Tags', 350, 1, 'Design B', null],
                ['1600000005', 'Product E | Collection | Tags', 350, 1, null, null],
            ],
            array_map(static fn (ExternalLine $line): array => [$line->externalRef, $line->name, $line->unitPrice->amount(), $line->quantity, $line->variant, $line->sku], $sale->lines),
        );
    }

    public function testARecordedCanceledReceiptIsCancelledWhenEtsyLastUpdatedIt(): void
    {
        $recording = self::recorded('canceled-receipt.json');

        $sale = (new EtsyPayloadMapper())->sale(Json::object($recording, 'receipt'));

        self::assertSame('2026-08-13T16:00:23+00:00', $sale->cancelledAt?->format(\DATE_ATOM));
        self::assertSame('2026-08-09T00:57:00+00:00', $sale->placedAt->format(\DATE_ATOM));
        self::assertSame([2_000, 700], [$sale->charged->amount(), $sale->shipping->amount()]);
        self::assertSame(['Design A', 'Design B'], array_map(static fn (ExternalLine $line): ?string => $line->variant, $sale->lines));
    }

    /**
     * @return array<mixed>
     */
    private static function recorded(string $file): array
    {
        return Json::decode((string) file_get_contents(__DIR__.'/../../../../Fixtures/etsy/recorded/'.$file));
    }
}
