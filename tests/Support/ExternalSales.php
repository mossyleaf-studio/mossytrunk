<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Integration\Application\CompleteAuthorization\CompleteAuthorizationHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ConfigureConnection\ConnectionSettings;
use App\Integration\Application\ExternalLine;
use App\Integration\Application\ExternalSale;
use App\Integration\Domain\SalesContext;
use App\Integration\Domain\UnknownItems;
use App\Order\Domain\PaymentMethod;
use App\Shared\Domain\Money;
use Symfony\Bundle\FrameworkBundle\Test\TestContainer;
use Symfony\Component\DependencyInjection\Container;

final class ExternalSales
{
    /**
     * @param list<ExternalLine> $lines
     */
    public static function sumUp(string $code, \DateTimeImmutable $placedAt, Money $charged, array $lines, ?PaymentMethod $paymentMethod = null, ?Money $fee = null): ExternalSale
    {
        return new ExternalSale($code, $code, $placedAt, $lines, $charged, Money::zero(), $paymentMethod, $fee);
    }

    /**
     * @param list<ExternalLine> $lines
     *
     * @return array<string, mixed>
     */
    public static function etsy(string $receiptId, \DateTimeImmutable $placedAt, array $lines, int $discount = 0, int $shipping = 0, ?\DateTimeImmutable $cancelledAt = null): array
    {
        return [
            'receipt_id' => $receiptId,
            'status' => null === $cancelledAt ? 'Completed' : 'Canceled',
            'create_timestamp' => $placedAt->getTimestamp(),
            'update_timestamp' => ($cancelledAt ?? $placedAt)->getTimestamp(),
            'discount_amt' => ['amount' => $discount, 'divisor' => 100],
            'total_shipping_cost' => ['amount' => $shipping, 'divisor' => 100],
            'transactions' => array_map(static fn (ExternalLine $line): array => [
                'listing_id' => $line->externalRef,
                'title' => $line->name,
                'price' => ['amount' => $line->unitPrice->amount(), 'divisor' => 100],
                'quantity' => $line->quantity,
                'sku' => $line->sku,
                'variations' => null === $line->variant ? [] : [['formatted_value' => $line->variant]],
            ], $lines),
        ];
    }

    /**
     * @param list<ExternalLine> $lines
     */
    public static function website(string $reference, \DateTimeImmutable $placedAt, array $lines, int $shipping = 0, ?\DateTimeImmutable $cancelledAt = null): ExternalSale
    {
        $goods = Money::sum(array_map(static fn (ExternalLine $line): Money => $line->unitPrice->multiply($line->quantity), $lines));

        return new ExternalSale($reference, $reference, $placedAt, $lines, $goods, Money::cents($shipping), PaymentMethod::Card, Money::zero(), $cancelledAt);
    }

    public static function line(string $name, Money $unitPrice, int $quantity = 1, ?string $category = null, ?string $variant = null): ExternalLine
    {
        return new ExternalLine(mb_strtolower(trim($name)), $name, $unitPrice, $quantity, $variant, $category);
    }

    public static function listing(string $listingId, string $title, int $unitPrice, int $quantity = 1, ?string $variation = null, ?string $sku = null, ?string $productId = null): ExternalLine
    {
        return new ExternalLine($listingId, $title, Money::cents($unitPrice), $quantity, $variation, sku: $sku, productId: $productId);
    }

    /**
     * @param array<string, string> $fields
     */
    public static function connect(AddConnectionHandler $add, string $service, array $fields, ?SalesContext $salesContext = null, ?UnknownItems $unknownItems = null): void
    {
        $add(new ConnectionSettings($service, $fields, $salesContext, $unknownItems));
    }

    public static function connectEtsy(Container $container, ?SalesContext $salesContext = null, ?UnknownItems $unknownItems = null): void
    {
        \assert($container instanceof TestContainer);
        self::connect($container->get(AddConnectionHandler::class), 'etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret'], $salesContext, $unknownItems);
        $container->get(CompleteAuthorizationHandler::class)('etsy', 'code', 'verifier', 'https://app.test/settings/etsy/callback');
    }
}
