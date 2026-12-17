<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Etsy;

use App\Integration\Application\Authorization;
use App\Integration\Application\AuthorizingConnector;
use App\Integration\Application\CatalogueReading;
use App\Integration\Application\Credentials;
use App\Integration\Application\DescribedListing;
use App\Integration\Application\DescriptionReading;
use App\Integration\Application\Exception\ServiceNotConnected;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\LinePrices;
use App\Integration\Application\ReferencePublishing;
use App\Integration\Application\ServiceDescription;
use App\Integration\Application\ServiceField;
use App\Integration\Application\Tokens;
use App\Integration\Application\UnreadableSale;
use App\Integration\Domain\SalesContext;
use App\Integration\Domain\UnknownItems;
use App\Integration\Infrastructure\Connector\ReadableSale;
use App\Shared\Infrastructure\Http\Json;

final readonly class EtsyConnector implements AuthorizingConnector, CatalogueReading, ReferencePublishing, DescriptionReading
{
    public const string KEY = 'etsy';

    public function __construct(
        private EtsyOAuthGateway $oauth,
        private EtsyShopGateway $shops,
        private EtsyListingsGateway $listings,
        private EtsyCatalogueMapper $catalogue,
        private EtsyInventorySkus $inventorySkus,
        private EtsyDescriptions $descriptions,
        private EtsyPayloadMapper $mapper,
    ) {
    }

    public function describe(): ServiceDescription
    {
        return new ServiceDescription(
            self::KEY,
            'Etsy',
            'services.etsy.summary',
            [
                new ServiceField('keystring', 'services.etsy.fields.keystring', pattern: '/^[A-Za-z0-9]{1,64}$/', patternMessage: 'services.fields.alphanumeric', maxLength: 64),
                new ServiceField('shared_secret', 'services.etsy.fields.sharedSecret', secret: true, maxLength: 200),
            ],
            SalesContext::Online,
            UnknownItems::LinkByHand,
            LinePrices::Listed,
            'services.etsy.instructions',
        );
    }

    public function sales(Credentials $credentials, ?\DateTimeImmutable $since): iterable
    {
        $paid = $this->shops->paidReceipts(self::app($credentials), $this->accessToken($credentials), $this->shopId($credentials), $since);
        $fees = new EtsyFees($paid->receipts, $paid->entries, $paid->payments);

        return array_map(fn (array $receipt): ExternalSale|UnreadableSale => ReadableSale::of(fn (array $each): ExternalSale => $this->mapper->sale($each, $fees->of(Json::string($each['receipt_id'] ?? ''))), $receipt, 'receipt_id'), $paid->receipts);
    }

    public function catalogueLines(Credentials $credentials): iterable
    {
        foreach ($this->listings->activeListings(self::app($credentials), $this->accessToken($credentials), $this->shopId($credentials)) as $listing) {
            yield from $this->catalogue->lines($listing);
        }
    }

    public function describedListings(Credentials $credentials): iterable
    {
        foreach ($this->listings->describedListings(self::app($credentials), $this->accessToken($credentials), $this->shopId($credentials)) as $listing) {
            yield new DescribedListing(Json::string($listing['listing_id'] ?? ''), $this->catalogue->lines($listing), $this->descriptions->of($listing));
        }
    }

    public function publishReferences(Credentials $credentials, array $references): int
    {
        $skus = [];
        foreach ($references as $reference) {
            $skus[$reference->externalRef][$reference->variation ?? ''] = $reference->sku;
        }

        $app = self::app($credentials);
        $accessToken = $this->accessToken($credentials);
        $updated = 0;
        foreach ($skus as $listingId => $skuByVariation) {
            $inventory = $this->inventorySkus->withSkus($this->listings->inventory($app, $accessToken, (string) $listingId), $skuByVariation);
            if (null !== $inventory) {
                $this->listings->updateInventory($app, $accessToken, (string) $listingId, $inventory);
                ++$updated;
            }
        }

        return $updated;
    }

    public function authorizationUrl(Credentials $credentials, string $redirectUri, string $state, string $codeChallenge): string
    {
        return $this->oauth->authorizationUrl(self::app($credentials), $redirectUri, $state, $codeChallenge);
    }

    public function authorize(Credentials $credentials, string $code, string $codeVerifier, string $redirectUri): Authorization
    {
        $app = self::app($credentials);
        $tokens = $this->oauth->exchangeCode($app, $code, $codeVerifier, $redirectUri);
        $shop = $this->shops->shop($app, $tokens->accessToken);

        return new Authorization($tokens, $shop->id, $shop->name);
    }

    public function refresh(Credentials $credentials): Tokens
    {
        return $this->oauth->refresh(self::app($credentials), $credentials->refreshToken ?? throw new ServiceNotConnected('Etsy'));
    }

    private function shopId(Credentials $credentials): string
    {
        return $credentials->accountId ?? throw new ServiceNotConnected('Etsy');
    }

    private function accessToken(Credentials $credentials): string
    {
        return $credentials->accessToken ?? throw new ServiceNotConnected('Etsy');
    }

    private static function app(Credentials $credentials): EtsyApp
    {
        return new EtsyApp($credentials->get('keystring'), $credentials->get('shared_secret'));
    }
}
