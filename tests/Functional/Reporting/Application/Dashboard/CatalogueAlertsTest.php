<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reporting\Application\Dashboard;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\ArchiveProduct\ArchiveProductHandler;
use App\Product\Application\ArchiveProductType\ArchiveProductTypeHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Domain\ProductKind;
use App\Reporting\Application\Dashboard\GetDashboard\GetDashboardHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CatalogueAlertsTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testEveryVariantSlotAtOrBelowTheThresholdIsLowAndNegativeStockIsCountedApart(): void
    {
        $atThreshold = self::createProduct('Au seuil', 400, 100, [], null, 3);
        $aboveThreshold = self::createProduct('Au-dessus', 400, 100, [], null, 3);
        $empty = self::createProduct('Vide', 400, 100, [], null, 3);
        $negative = self::createProduct('Négatif', 400, 100, [], null, 3);
        $zeroThreshold = self::createProduct('Seuil zéro', 400, 100, [], null, 0);
        $this->restock($atThreshold, 3);
        $this->restock($aboveThreshold, 4);
        $this->restock($zeroThreshold, 1);
        $this->sell($negative, 1);
        $oneVariantEmpty = self::createProduct('Variantes', 400, 100, ['S', 'M'], (string) self::getContainer()->get(CreateProductTypeHandler::class)('Print')->id(), 3);
        self::getContainer()->get(RestockHandler::class)(new Restock($oneVariantEmpty, 'S', 50, 5_000));

        self::assertSame([3, 1, 0], $this->alerts());
    }

    public function testArchivedProductsAndProductsOfArchivedTypesAreNotCounted(): void
    {
        $container = self::getContainer();
        $archiveType = $container->get(ArchiveProductTypeHandler::class);
        $archiveProduct = $container->get(ArchiveProductHandler::class);
        $retired = (string) $container->get(CreateProductTypeHandler::class)('Retiré')->id();
        self::createProduct('Actif', 400);
        $archived = self::createProduct('Archivé', 400);
        $archivedNegative = self::createProduct('Archivé négatif', 400, 100);
        self::createProduct('Type archivé', 400, 0, [], $retired);
        $this->sell($archivedNegative, 1);
        $archiveProduct($archived);
        $archiveProduct($archivedNegative);
        $archiveType($retired);

        self::assertSame([1, 0, 1], $this->alerts());
    }

    public function testSuppliesAreCountedApartFromArticles(): void
    {
        $container = self::getContainer();
        $create = $container->get(CreateProductHandler::class);
        $create(new CreateProduct('Pochette', 0, kind: ProductKind::Supply));
        $stocked = (string) $create(new CreateProduct('Flyer', 0, kind: ProductKind::Supply));
        $this->restock($stocked, 20);
        self::createProduct('Print', 400, 100);

        self::assertSame([1, 0, 1], $this->alerts(ProductKind::Supply));
        self::assertSame([1, 0, 0], $this->alerts());
    }

    private function restock(string $productId, int $quantity): void
    {
        self::getContainer()->get(RestockHandler::class)(new Restock($productId, null, $quantity, $quantity * 100));
    }

    private function sell(string $productId, int $quantity): void
    {
        $container = self::getContainer();
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2027-03-06'), new \DateTimeImmutable('2027-03-06')));
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2027-03-06 12:00'), [new RequestedLine($productId, null, $quantity)]));
    }

    /**
     * @return array{int, int, int}
     */
    private function alerts(ProductKind $kind = ProductKind::Article): array
    {
        $container = self::getContainer();
        $container->get('doctrine')->getManager()->clear();
        $dashboard = $container->get(GetDashboardHandler::class)(2027);

        $alerts = ProductKind::Supply === $kind ? $dashboard->alerts->supply : $dashboard->alerts->article;

        return [$alerts->lowStock, $alerts->negativeStock, $alerts->withoutCost];
    }
}
