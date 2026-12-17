<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Infrastructure\Connector;

use App\Tests\Support\JsonContract;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase;

final class PayloadContractsTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/';

    public function testTheSumUpFixtureAndTheRecordedPaymentsFollowTheContract(): void
    {
        foreach (self::list(self::read('sumup/transactions.json'), 'items') as $index => $item) {
            JsonContract::assertValid('sumup', 'transaction', $item, 'sumup/transactions.json item '.$index);
        }
        foreach (self::recorded('sumup') as $file => $payment) {
            JsonContract::assertValid('sumup', 'transaction', $payment, $file);
        }
    }

    public function testTheEtsyFixturesFollowTheContract(): void
    {
        foreach (self::list(self::read('etsy/receipts.json'), 'results') as $index => $receipt) {
            JsonContract::assertValid('etsy', 'receipt', $receipt, 'etsy/receipts.json result '.$index);
        }
        $ledger = self::read('etsy/ledger.json');
        foreach (self::list($ledger, 'entries') as $index => $entry) {
            JsonContract::assertValid('etsy', 'ledgerEntry', $entry, 'etsy/ledger.json entry '.$index);
        }
        foreach (self::list($ledger, 'payments') as $index => $payment) {
            JsonContract::assertValid('etsy', 'payment', $payment, 'etsy/ledger.json payment '.$index);
        }
        foreach (self::list(self::read('etsy/listings.json'), 'results') as $index => $listing) {
            JsonContract::assertValid('etsy', 'listing', $listing, 'etsy/listings.json result '.$index);
        }
    }

    public function testTheRecordedEtsyReceiptsFollowTheContract(): void
    {
        foreach (self::recorded('etsy') as $file => $recording) {
            JsonContract::assertValid('etsy', 'receipt', $recording->receipt, $file.' receipt');
            foreach (self::list($recording, 'payments') as $index => $payment) {
                JsonContract::assertValid('etsy', 'payment', $payment, $file.' payment '.$index);
            }
            foreach (self::list($recording, 'ledger_entries') as $index => $entry) {
                JsonContract::assertValid('etsy', 'ledgerEntry', $entry, $file.' ledger entry '.$index);
            }
        }
    }

    public function testTheWebsiteFixtureFollowsTheContract(): void
    {
        JsonContract::assertValid('website', 'orders', self::read('website/orders.json'), 'website/orders.json');
    }

    public function testASumUpTransactionWithoutItsAmountIsRefused(): void
    {
        $card = self::read('sumup/recorded/card-payment.json');

        JsonContract::assertRefused('sumup', 'transaction', JsonContract::renamed($card, 'amount', 'total_amount'), 'amount');
    }

    public function testAnEtsyReceiptWithoutItsCreationDateIsRefused(): void
    {
        $receipt = self::read('etsy/recorded/paid-receipt.json')->receipt;
        Assert::assertInstanceOf(\stdClass::class, $receipt);

        JsonContract::assertRefused('etsy', 'receipt', JsonContract::renamed($receipt, 'create_timestamp', 'created_at'), 'create_timestamp');
    }

    public function testAWebsiteOrderWithoutItsDateIsRefused(): void
    {
        $order = self::list(self::read('website/orders.json'), 'orders')[0];
        Assert::assertInstanceOf(\stdClass::class, $order);

        JsonContract::assertRefused('website', 'order', JsonContract::renamed($order, 'placedAt', 'placed_at'), 'placedAt');
    }

    private static function read(string $path): \stdClass
    {
        return JsonContract::read(self::FIXTURES.$path);
    }

    /**
     * @return array<mixed>
     */
    private static function list(\stdClass $payload, string $property): array
    {
        Assert::assertObjectHasProperty($property, $payload);
        Assert::assertIsArray($payload->{$property});

        return $payload->{$property};
    }

    /**
     * @return array<string, \stdClass>
     */
    private static function recorded(string $service): array
    {
        $files = glob(self::FIXTURES.$service.'/recorded/*.json');
        Assert::assertNotEmpty($files);

        return array_combine(array_map('basename', $files), array_map(JsonContract::read(...), $files));
    }
}
