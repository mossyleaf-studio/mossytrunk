<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Website;

use App\Integration\Application\CancellationAtSource;
use App\Integration\Application\CatalogueChanges;
use App\Integration\Application\CataloguePublishing;
use App\Integration\Application\Credentials;
use App\Integration\Application\LinePrices;
use App\Integration\Application\ServiceDescription;
use App\Integration\Application\ServiceField;
use App\Integration\Domain\SalesContext;
use App\Integration\Domain\UnknownItems;
use App\Shared\Application\Translator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class WebsiteConnector implements CataloguePublishing, CancellationAtSource
{
    public const string KEY = 'website';

    public function __construct(
        private WebsiteGateway $gateway,
        private Translator $translator,
        #[Autowire(param: 'app.website.address_pattern')]
        private string $addressPattern,
    ) {
    }

    public function describe(): ServiceDescription
    {
        return new ServiceDescription(
            self::KEY,
            $this->label(),
            'services.website.summary',
            [
                new ServiceField('address', 'services.website.fields.address', pattern: $this->addressPattern, patternMessage: 'services.fields.httpsOrigin', hint: 'services.website.fields.addressHint', bindsSecrets: true),
                new ServiceField('token', 'services.website.fields.token', secret: true, pattern: '/^[\x21-\x7E]+\z/', patternMessage: 'services.fields.bearerToken', hint: 'services.website.fields.tokenHint', maxLength: 500),
            ],
            SalesContext::Online,
            UnknownItems::LinkByHand,
            LinePrices::Listed,
        );
    }

    public function sales(Credentials $credentials, ?\DateTimeImmutable $since): iterable
    {
        return $this->gateway->paidOrders($this->access($credentials));
    }

    public function publishCatalogue(Credentials $credentials, array $products, array $events, array $leftOut): CatalogueChanges
    {
        return $this->gateway->replaceCatalogue($this->access($credentials), $products, $events, $leftOut);
    }

    public function ordersAdminUrl(Credentials $credentials): string
    {
        return $credentials->get('address').'/admin/orders';
    }

    private function access(Credentials $credentials): WebsiteAccess
    {
        return new WebsiteAccess($credentials->get('address'), $credentials->get('token'), $this->label());
    }

    private function label(): string
    {
        return $this->translator->trans('services.website.label');
    }
}
