<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

use App\Integration\Application\Exception\ServiceUnavailable;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Application\Tokens;
use App\Shared\Infrastructure\Http\Json;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

final class FakeEtsyGateway implements EtsyOAuthGateway, EtsyShopGateway, EtsyListingsGateway, ResetInterface
{
    public const string UNREADABLE_KEYSTRING = 'unreadable';

    /** @var list<array<string, mixed>>|null */
    private ?array $receipts = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $listings = null;

    /** @var array<string, array<string, mixed>> */
    private array $updates = [];

    private ?ServiceUnavailable $describingFailure = null;
    private ?ServiceUnavailable $receiptsFailure = null;
    private ?ServiceUnavailable $exchangeFailure = null;
    private ?ServiceUnavailable $listingsFailure = null;

    private ?\DateTimeImmutable $receiptsSince = null;

    private int $receiptsServed = 0;

    private int $calls = 0;

    public function __construct(
        private readonly ClockInterface $clock,
        #[Autowire('%kernel.project_dir%/tests/Fixtures/etsy/receipts.json')]
        private readonly string $fixture,
        #[Autowire('%kernel.project_dir%/tests/Fixtures/etsy/listings.json')]
        private readonly string $listingsFixture,
        #[Autowire('%kernel.project_dir%/tests/Fixtures/etsy/ledger.json')]
        private readonly string $ledgerFixture,
    ) {
    }

    public function reset(): void
    {
        $this->receipts = null;
        $this->listings = null;
        $this->updates = [];
        $this->describingFailure = null;
        $this->receiptsFailure = null;
        $this->exchangeFailure = null;
        $this->listingsFailure = null;
        $this->receiptsSince = null;
        $this->receiptsServed = 0;
        $this->calls = 0;
    }

    /**
     * @param list<array<string, mixed>> $listings
     */
    public function willList(array $listings): void
    {
        $this->listings = [];
        foreach ($listings as $listing) {
            $this->listings[Json::string($listing['listing_id'] ?? '')] = $listing;
        }
    }

    public function willFailDescribing(ServiceUnavailable $failure): void
    {
        $this->describingFailure = $failure;
    }

    public function willFailListings(ServiceUnavailable $failure): void
    {
        $this->listingsFailure = $failure;
    }

    public function willFailExchange(ServiceUnavailable $failure): void
    {
        $this->exchangeFailure = $failure;
    }

    public function willFailReceipts(ServiceUnavailable $failure): void
    {
        $this->receiptsFailure = $failure;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function updates(): array
    {
        return $this->updates;
    }

    /**
     * @param list<array<string, mixed>> $receipts
     */
    public function willReturn(array $receipts): void
    {
        $this->receipts = $receipts;
    }

    public function authorizationUrl(EtsyApp $app, string $redirectUri, string $state, string $codeChallenge): string
    {
        ++$this->calls;

        return $redirectUri.'?'.http_build_query(['code' => 'fake-code', 'state' => $state]);
    }

    public function exchangeCode(EtsyApp $app, string $code, string $codeVerifier, string $redirectUri): Tokens
    {
        ++$this->calls;
        if (null !== $this->exchangeFailure) {
            throw $this->exchangeFailure;
        }

        return new Tokens('fake-access', 'fake-refresh', $this->clock->now()->modify('+1 hour'));
    }

    public function refresh(EtsyApp $app, string $refreshToken): Tokens
    {
        ++$this->calls;

        return new Tokens('fake-access-renewed', 'fake-refresh', $this->clock->now()->modify('+1 hour'));
    }

    public function shop(EtsyApp $app, string $accessToken): EtsyShop
    {
        ++$this->calls;

        return new EtsyShop('12345678', 'Atelier Mousse sur Etsy');
    }

    public function calls(): int
    {
        return $this->calls;
    }

    public function receiptsSince(): ?\DateTimeImmutable
    {
        return $this->receiptsSince;
    }

    public function receiptsServed(): int
    {
        return $this->receiptsServed;
    }

    public function paidReceipts(EtsyApp $app, string $accessToken, string $shopId, ?\DateTimeImmutable $since): EtsyReceipts
    {
        ++$this->calls;
        if (null !== $this->receiptsFailure) {
            throw $this->receiptsFailure;
        }
        $this->receiptsSince = $since;
        $served = $this->served();
        $receipts = array_values(array_filter($served->receipts, static fn (array $receipt): bool => null === $since || (int) Json::number($receipt['create_timestamp'] ?? $receipt['created_timestamp'] ?? 0) >= $since->getTimestamp()));
        $this->receiptsServed = \count($receipts);

        return new EtsyReceipts($receipts, $served->entries, $served->payments);
    }

    private function served(): EtsyReceipts
    {
        if (null !== $this->receipts) {
            return new EtsyReceipts($this->receipts);
        }

        $ledger = Json::object(json_decode((string) file_get_contents($this->ledgerFixture), true, flags: \JSON_THROW_ON_ERROR));

        return new EtsyReceipts(
            Json::objects(Json::object(json_decode((string) file_get_contents($this->fixture), true, flags: \JSON_THROW_ON_ERROR))['results'] ?? []),
            Json::objects($ledger['entries'] ?? []),
            Json::objects($ledger['payments'] ?? []),
        );
    }

    public function activeListings(EtsyApp $app, string $accessToken, string $shopId): iterable
    {
        ++$this->calls;
        if (null !== $this->listingsFailure) {
            throw $this->listingsFailure;
        }

        return array_values($this->listed());
    }

    public function describedListings(EtsyApp $app, string $accessToken, string $shopId): iterable
    {
        ++$this->calls;
        if (self::UNREADABLE_KEYSTRING === $app->keystring) {
            throw new ServiceUnreachable('Etsy', 'api.etsy.com');
        }
        if (null !== $this->describingFailure) {
            throw $this->describingFailure;
        }

        return array_values($this->listed());
    }

    public function inventory(EtsyApp $app, string $accessToken, string $listingId): array
    {
        ++$this->calls;
        if (null !== $this->listingsFailure) {
            throw $this->listingsFailure;
        }

        return Json::object($this->listed()[$listingId]['inventory'] ?? []);
    }

    public function updateInventory(EtsyApp $app, string $accessToken, string $listingId, array $inventory): void
    {
        ++$this->calls;
        $this->updates[$listingId] = $inventory;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function listed(): array
    {
        if (null === $this->listings) {
            $this->willList(Json::objects(Json::object(json_decode((string) file_get_contents($this->listingsFixture), true, flags: \JSON_THROW_ON_ERROR))['results'] ?? []));
        }

        return $this->listings ?? [];
    }
}
