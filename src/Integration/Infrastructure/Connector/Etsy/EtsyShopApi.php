<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

use App\Integration\Application\Exception\AccountWithoutShop;
use App\Shared\Infrastructure\Http\Json;
use Psr\Clock\ClockInterface;

final readonly class EtsyShopApi implements EtsyShopGateway
{
    private const int LEDGER_WINDOW = 30 * 86_400;

    public function __construct(
        private EtsyHttp $http,
        private ClockInterface $clock,
    ) {
    }

    public function shop(EtsyApp $app, string $accessToken): EtsyShop
    {
        $shopId = Json::string($this->http->get($app, $accessToken, '/v3/application/users/me')['shop_id'] ?? '');
        if ('' === $shopId) {
            throw new AccountWithoutShop('Etsy');
        }

        return new EtsyShop($shopId, Json::string($this->http->get($app, $accessToken, '/v3/application/shops/'.rawurlencode($shopId))['shop_name'] ?? $shopId));
    }

    public function paidReceipts(EtsyApp $app, string $accessToken, string $shopId, ?\DateTimeImmutable $since): EtsyReceipts
    {
        $receipts = iterator_to_array($this->http->pages($app, $accessToken, \sprintf('/v3/application/shops/%s/receipts', rawurlencode($shopId)), array_filter(['was_paid' => 'true', 'min_created' => $since?->getTimestamp()], static fn (int|string|null $value): bool => null !== $value)), false);
        if ([] === $receipts) {
            return new EtsyReceipts();
        }

        $entries = $this->ledgerEntries($app, $accessToken, $shopId, min(array_map(static fn (array $receipt): int => (int) Json::number($receipt['create_timestamp'] ?? $receipt['created_timestamp'] ?? 0), $receipts)));
        $payments = [];
        foreach ($receipts as $receipt) {
            array_push($payments, ...$this->receiptPayments($app, $accessToken, $shopId, Json::string($receipt['receipt_id'] ?? '')));
        }

        return new EtsyReceipts($receipts, $entries, $payments);
    }

    /**
     * @return array<string, mixed>
     */
    public function receipt(EtsyApp $app, string $accessToken, string $shopId, string $receiptId): array
    {
        return $this->http->get($app, $accessToken, \sprintf('/v3/application/shops/%s/receipts/%s', rawurlencode($shopId), rawurlencode($receiptId)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function receiptPayments(EtsyApp $app, string $accessToken, string $shopId, string $receiptId): array
    {
        return Json::objects($this->http->get($app, $accessToken, \sprintf('/v3/application/shops/%s/receipts/%s/payments', rawurlencode($shopId), rawurlencode($receiptId)), emptyWhenMissing: true)['results'] ?? []);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function ledgerEntries(EtsyApp $app, string $accessToken, string $shopId, int $since): array
    {
        $entries = [];
        $now = $this->clock->now()->getTimestamp();
        for ($from = $since; $from <= $now; $from += self::LEDGER_WINDOW) {
            array_push($entries, ...$this->http->pages($app, $accessToken, \sprintf('/v3/application/shops/%s/payment-account/ledger-entries', rawurlencode($shopId)), ['min_created' => $from, 'max_created' => min($now, $from + self::LEDGER_WINDOW - 1)]));
        }

        return $entries;
    }
}
