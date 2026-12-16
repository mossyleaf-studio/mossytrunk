<?php

declare(strict_types=1);

namespace App\Integration\Application\PublishCatalogue;

use App\Integration\Application\Connectors;
use App\Integration\Application\DescriptionReading;
use App\Integration\Application\Exception\ServiceNotConfigured;
use App\Integration\Application\Exception\ServiceNotConnected;
use App\Integration\Application\Exception\ServiceUnavailable;
use App\Integration\Application\ImportSales\ImportedCatalogues;
use App\Integration\Application\ServiceCredentials;
use App\Integration\Application\StockedProduct;
use App\Integration\Domain\ExternalItemRepository;
use App\Integration\Domain\ServiceConnection;
use App\Integration\Domain\ServiceConnectionRepository;
use Psr\Log\LoggerInterface;

final readonly class ProductDescriptions
{
    public function __construct(
        private Connectors $connectors,
        private ServiceConnectionRepository $connections,
        private ServiceCredentials $credentials,
        private ExternalItemRepository $items,
        private ImportedCatalogues $catalogues,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<StockedProduct> $products
     */
    public function of(array $products): DescribedCatalogue
    {
        $catalogue = new DescribedCatalogue($products);
        foreach ($this->connectors->describing() as $connector) {
            $connection = $this->connections->find($connector->describe()->key);
            $texts = null === $connection ? null : $this->texts($connector, $connection);
            if (null !== $texts) {
                $catalogue = $catalogue->describedBy($connector->describe()->label, $texts);
            }
        }

        return $catalogue;
    }

    private function texts(DescriptionReading $connector, ServiceConnection $connection): ?ListingTexts
    {
        try {
            $listings = iterator_to_array($connector->describedListings($this->credentials->authorized($connection)), false);
        } catch (ServiceNotConnected|ServiceNotConfigured) {
            return null;
        } catch (ServiceUnavailable $failure) {
            $this->logger->warning('The {service} listings could not be read for the descriptions.', ['service' => $connection->service(), 'failure' => $failure::class]);

            return ListingTexts::unread();
        }

        return ListingTexts::read($listings, new ListingProducts($this->items->ofService($connection->service()), $this->catalogues->create()->index));
    }
}
