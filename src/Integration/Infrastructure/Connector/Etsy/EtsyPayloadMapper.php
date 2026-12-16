<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

use App\Integration\Application\ExternalLine;
use App\Integration\Application\ExternalSale;
use App\Order\Domain\PaymentMethod;
use App\Shared\Domain\Money;
use App\Shared\Infrastructure\Http\Json;

final class EtsyPayloadMapper
{
    /**
     * @param array<string, mixed> $receipt
     */
    public function sale(array $receipt, ?Money $fee = null): ExternalSale
    {
        $id = Json::string($receipt['receipt_id'] ?? '');
        $lines = array_map(self::line(...), Json::objects($receipt['transactions'] ?? []));
        $listed = Money::sum(array_map(static fn (ExternalLine $line): Money => $line->unitPrice->multiply($line->quantity), $lines));

        return new ExternalSale(
            $id,
            'ETSY-'.$id,
            new \DateTimeImmutable('@'.Json::string($receipt['create_timestamp'] ?? $receipt['created_timestamp'] ?? '0')),
            $lines,
            $listed->subtract(EtsyMoney::of($receipt['discount_amt'] ?? null)),
            EtsyMoney::of($receipt['total_shipping_cost'] ?? null),
            PaymentMethod::Card,
            $fee,
            self::cancelledAt($receipt),
        );
    }

    /**
     * @param array<string, mixed> $receipt
     */
    private static function cancelledAt(array $receipt): ?\DateTimeImmutable
    {
        if ('canceled' !== strtolower(trim(Json::string($receipt['status'] ?? '')))) {
            return null;
        }

        return new \DateTimeImmutable('@'.Json::string($receipt['update_timestamp'] ?? $receipt['updated_timestamp'] ?? $receipt['create_timestamp'] ?? '0'));
    }

    /**
     * @param array<string, mixed> $transaction
     */
    private static function line(array $transaction): ExternalLine
    {
        $sku = trim(Json::string($transaction['sku'] ?? ''));
        $variations = array_values(array_filter(array_map(
            static fn (array $variation): string => trim(Json::string($variation['formatted_value'] ?? '')),
            Json::objects($transaction['variations'] ?? []),
        ), static fn (string $value): bool => '' !== $value));

        return new ExternalLine(
            Json::string($transaction['listing_id'] ?? ''),
            trim(Json::string($transaction['title'] ?? '')),
            EtsyMoney::of($transaction['price'] ?? null),
            max(1, (int) Json::number($transaction['quantity'] ?? 1)),
            [] === $variations ? null : implode(' / ', $variations),
            sku: '' === $sku ? null : $sku,
        );
    }
}
