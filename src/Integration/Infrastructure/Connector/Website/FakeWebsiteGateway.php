<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Website;

use App\Integration\Application\CatalogueChanges;
use App\Integration\Application\Exception\CatalogueRefused;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\StockedProduct;
use App\Integration\Application\UnreadableSale;
use App\Integration\Application\UpcomingEvent;
use App\Shared\Infrastructure\Http\Json;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

final class FakeWebsiteGateway implements WebsiteGateway, ResetInterface
{
    public const string UNREACHABLE_HOST = 'down.example';
    public const string REFUSING_HOST = 'refusing.example';

    /** @var list<ExternalSale|UnreadableSale>|null */
    private ?array $orders = null;

    /** @var list<StockedProduct> */
    private array $published = [];

    /** @var list<UpcomingEvent> */
    private array $events = [];

    /** @var list<string> */
    private array $leftOut = [];

    private int $calls = 0;

    public function __construct(
        private readonly WebsitePayloadMapper $mapper,
        #[Autowire('%kernel.project_dir%/tests/Fixtures/website/orders.json')]
        private readonly string $fixture,
    ) {
    }

    public function reset(): void
    {
        $this->orders = null;
        $this->published = [];
        $this->events = [];
        $this->leftOut = [];
        $this->calls = 0;
    }

    /**
     * @param list<ExternalSale|UnreadableSale> $orders
     */
    public function willReturn(array $orders): void
    {
        $this->orders = $orders;
    }

    public function calls(): int
    {
        return $this->calls;
    }

    public function paidOrders(WebsiteAccess $access): iterable
    {
        ++$this->calls;
        if (self::UNREACHABLE_HOST === $access->host()) {
            throw new ServiceUnreachable($access->label, $access->host());
        }
        if (null !== $this->orders) {
            return $this->orders;
        }

        $payload = json_decode((string) file_get_contents($this->fixture), true, flags: \JSON_THROW_ON_ERROR);

        return $this->mapper->sales(Json::object($payload)['orders'] ?? null);
    }

    public function replaceCatalogue(WebsiteAccess $access, array $products, array $events, array $leftOut): CatalogueChanges
    {
        ++$this->calls;
        if (self::REFUSING_HOST === $access->host()) {
            throw new CatalogueRefused($access->label, 'HTTP 422');
        }
        $known = array_column($this->published, 'id');
        $sent = array_column($products, 'id');
        $this->published = $products;
        $this->events = $events;
        $this->leftOut = $leftOut;

        return new CatalogueChanges(\count(array_diff($sent, $known)), \count(array_intersect($sent, $known)), \count(array_diff($known, $sent)));
    }

    /**
     * @return list<StockedProduct>
     */
    public function published(): array
    {
        return $this->published;
    }

    /**
     * @return list<UpcomingEvent>
     */
    public function events(): array
    {
        return $this->events;
    }

    /**
     * @return list<string>
     */
    public function leftOut(): array
    {
        return $this->leftOut;
    }
}
