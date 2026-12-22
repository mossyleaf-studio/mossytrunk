<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Application;

use App\Accounting\Application\DeclarePeriod\DeclarePeriodHandler;
use App\Accounting\Infrastructure\Persistence\Doctrine\DoctrineOrdersExport;
use App\Accounting\Infrastructure\Persistence\Doctrine\DoctrineUrssafDeclarationRepository;
use App\Commission\Application\CreateCommission\CreateCommission;
use App\Commission\Application\CreateCommission\CreateCommissionHandler;
use App\Commission\Application\CreateCustomer\CreateCustomer;
use App\Commission\Application\CreateCustomer\CreateCustomerHandler;
use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\CommissionItem;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerKind;
use App\Commission\Infrastructure\Persistence\Doctrine\DoctrineCommissionRepository;
use App\Commission\Infrastructure\Persistence\Doctrine\DoctrineCommissionSummaries;
use App\Commission\Infrastructure\Persistence\Doctrine\DoctrineCustomerRepository;
use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\CreateGabarit\CreateGabarit;
use App\Design\Application\CreateGabarit\CreateGabaritHandler;
use App\Design\Application\DeclineDesign\DeclineDesignHandler;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\ListDesigns\ListDesignsHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Design\Domain\Gabarit;
use App\Design\Infrastructure\Persistence\Doctrine\DoctrineDesignCollectionRepository;
use App\Design\Infrastructure\Persistence\Doctrine\DoctrineDesignRepository;
use App\Design\Infrastructure\Persistence\Doctrine\DoctrineGabaritRepository;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Discount\Infrastructure\Persistence\Doctrine\DoctrineDiscountRuleRepository;
use App\Event\Application\GetEvent\GetEventHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Infrastructure\Persistence\Doctrine\DoctrineEventRepository;
use App\Identity\Domain\Workspace;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Domain\ExternalItem;
use App\Integration\Domain\ServiceConnection;
use App\Integration\Infrastructure\Persistence\Doctrine\DbalArticleNames;
use App\Integration\Infrastructure\Persistence\Doctrine\DbalStockedCatalogue;
use App\Integration\Infrastructure\Persistence\Doctrine\DoctrineExternalItemRepository;
use App\Integration\Infrastructure\Persistence\Doctrine\DoctrineServiceConnectionRepository;
use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Order;
use App\Order\Infrastructure\Persistence\Doctrine\DoctrineImportedOrders;
use App\Order\Infrastructure\Persistence\Doctrine\DoctrineOrderCounts;
use App\Order\Infrastructure\Persistence\Doctrine\DoctrineOrderRepository;
use App\Order\Infrastructure\Persistence\Doctrine\DoctrineOrdersToCheck;
use App\Order\Infrastructure\Persistence\Doctrine\DoctrineOrderSummaries;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettings;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettingsHandler;
use App\Planning\Application\GetEventPreparation\GetEventPreparationHandler;
use App\Planning\Application\GetPlanning\GetPlanningHandler;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionRelease;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionReleaseHandler;
use App\Planning\Application\PlanDesignRelease\PlanDesignRelease;
use App\Planning\Application\PlanDesignRelease\PlanDesignReleaseHandler;
use App\Planning\Application\PlanRestock\PlanRestock;
use App\Planning\Application\PlanRestock\PlanRestockHandler;
use App\Planning\Domain\PlannedStep;
use App\Planning\Infrastructure\Persistence\Doctrine\DoctrinePlanningSettingsRepository;
use App\Planning\Infrastructure\Persistence\Doctrine\DoctrineReleaseRepository;
use App\Planning\Infrastructure\Persistence\Doctrine\DoctrineRestockRepository;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProductTypes\ListProductTypesHandler;
use App\Product\Domain\Product;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductType;
use App\Product\Infrastructure\Persistence\Doctrine\DoctrineProductRepository;
use App\Product\Infrastructure\Persistence\Doctrine\DoctrineProductTypeRepository;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\GetSupplierOrder\GetSupplierOrderHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\ReceiveSupplierOrder\ReceiveSupplierOrderHandler;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Purchasing\Infrastructure\Persistence\Doctrine\DoctrineSupplierOrderRepository;
use App\Purchasing\Infrastructure\Persistence\Doctrine\DoctrineSupplierRepository;
use App\Reference\Application\ChangeReferenceFormat\ChangeReferenceFormat;
use App\Reference\Application\ChangeReferenceFormat\ChangeReferenceFormatHandler;
use App\Reference\Domain\ReferenceKind;
use App\Reference\Infrastructure\Persistence\Doctrine\DoctrineOrderReferences;
use App\Reference\Infrastructure\Persistence\Doctrine\DoctrineReferenceFormatRepository;
use App\Reporting\Application\Dashboard\GetDashboard\GetDashboardHandler;
use App\Reporting\Application\ListEvents\ListEventsHandler;
use App\Reporting\Application\ProductsAnalysis\GetProductsAnalysisHandler;
use App\Reporting\Application\ProductsReport\GetProductsReportHandler;
use App\Reporting\Infrastructure\Persistence\Doctrine\DoctrineCatalogueAlerts;
use App\Reporting\Infrastructure\Persistence\Doctrine\DoctrineProductMovementLedger;
use App\Reporting\Infrastructure\Persistence\Doctrine\DoctrineProductSalesLedger;
use App\Reporting\Infrastructure\Persistence\Doctrine\DoctrineProductTypeNames;
use App\Reporting\Infrastructure\Persistence\Doctrine\DoctrineReportedProducts;
use App\Reporting\Infrastructure\Persistence\Doctrine\DoctrineSalesCalendar;
use App\Reporting\Infrastructure\Persistence\Doctrine\DoctrineSalesLedger;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Application\GetChannel\GetChannelHandler;
use App\Sales\Application\ListChannels\ListChannelsHandler;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\ChannelKind;
use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;
use App\Sales\Infrastructure\Persistence\Doctrine\DoctrineSalesChannelRepository;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use App\Stock\Application\GetProductStock\GetProductStockHandler;
use App\Stock\Application\GetStockSheet\GetStockSheetHandler;
use App\Stock\Application\ListStockChecks\ListStockChecksHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Stock\Infrastructure\Persistence\Doctrine\DoctrineProductStockSettingRepository;
use App\Stock\Infrastructure\Persistence\Doctrine\DoctrineStockCheckRepository;
use App\Stock\Infrastructure\Persistence\Doctrine\DoctrineStockRepository;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\TestMoment;
use App\Tests\Support\WorkspaceFilters\Arranged;
use App\Tests\Support\WorkspaceFilters\NeutralisedFilters;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Uid\Ulid;

final class WorkspaceFiltersTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    /**
     * @param \Closure(ContainerInterface, Arranged): mixed $read
     */
    #[DataProvider('readers')]
    public function testAReaderHidesAnotherWorkspaceUntilItsFilterIsNeutralised(string $neutralise, \Closure $read): void
    {
        $world = self::arrangeInAtelierA();
        self::actAsMemberOf('Atelier B');
        $container = self::getContainer();
        $container->get(EntityManagerInterface::class)->clear();

        self::assertFalse(self::sees($read, $container, $world), 'Atelier B must not see the data of Atelier A.');

        $container->get(EntityManagerInterface::class)->clear();
        try {
            if ('sql' === $neutralise) {
                NeutralisedFilters::$sql = true;
            } else {
                NeutralisedFilters::$owner = $container->get(EntityManagerInterface::class)->getRepository(Workspace::class)->findOneBy(['name' => 'Atelier A']);
            }
            self::assertTrue(self::sees($read, $container, $world), 'Without its workspace filter the reader must return the data of Atelier A, else the row proves nothing.');
        } finally {
            NeutralisedFilters::reset();
        }
    }

    public function testNamesAndDatesAreOnlyUniqueWithinAWorkspace(): void
    {
        self::arrangeInAtelierA();
        self::actAsMemberOf('Atelier B');
        $container = self::getContainer();

        $type = $container->get(CreateProductTypeHandler::class)('Print');
        self::createProduct('Forêt', 1_500, typeId: (string) $type->id());
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));

        self::assertCount(1, $container->get(ListProductTypesHandler::class)());
        self::assertSame(['Print Forêt'], array_column($container->get(ListProductsHandler::class)(), 'displayName'));
        self::assertCount(1, $container->get(ListEventsHandler::class)());
    }

    /**
     * @return iterable<string, array{string, \Closure}>
     */
    public static function readers(): iterable
    {
        yield 'DoctrineCommissionRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineCommissionRepository::class)->get(self::ulid($w('commission')))];
        yield 'DoctrineCommissionRepository::existsFor' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineCommissionRepository::class)->existsFor(self::reference($c, Customer::class, $w('customer')))];
        yield 'DoctrineCommissionSummaries::list' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineCommissionSummaries::class)->list()];
        yield 'DoctrineCustomerRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineCustomerRepository::class)->get(self::ulid($w('customer')))];
        yield 'DoctrineCustomerRepository::all' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineCustomerRepository::class)->all()];
        yield 'DoctrineOrdersExport::within' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineOrdersExport::class)->within(DateRange::year(2030))];
        yield 'DoctrineUrssafDeclarationRepository::find' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineUrssafDeclarationRepository::class)->find('2026-07')];
        yield 'DoctrineUrssafDeclarationRepository::all' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineUrssafDeclarationRepository::class)->all()];

        yield 'DoctrineImportedOrders::importedExternalIds' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineImportedOrders::class)->importedExternalIds('sumup', ['TFAKE0001'])];
        yield 'DoctrineImportedOrders::latestImportedPlacedAt' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineImportedOrders::class)->latestImportedPlacedAt('sumup')];
        yield 'DoctrineImportedOrders::awaitingSaleFees' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineImportedOrders::class)->awaitingSaleFees('sumup')];
        yield 'DoctrineImportedOrders::importedAsOneOf' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineImportedOrders::class)->importedAsOneOf('sumup', ['TFAKE0001'])];
        yield 'DoctrineOrdersToCheck::ofEvent' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrdersToCheck::class)->ofEvent(self::ulid($w('event')))];

        yield 'DoctrineCatalogueAlerts::counts' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineCatalogueAlerts::class)->counts()->article->withoutCost + $c->get(DoctrineCatalogueAlerts::class)->counts()->article->lowStock];
        yield 'DoctrineProductMovementLedger::sales' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductMovementLedger::class)->sales(self::ulid($w('product')), static fn (string $source): string => $source)];
        yield 'DoctrineProductMovementLedger::supplies' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductMovementLedger::class)->supplies(self::ulid($w('sleeve')))];
        yield 'DoctrineProductMovementLedger::losses' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductMovementLedger::class)->losses(self::ulid($w('product')))];
        yield 'DoctrineProductTypeNames::of' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductTypeNames::class)->of([self::ulid($w('product'))])];
        yield 'DbalArticleNames::of' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DbalArticleNames::class)->of([self::ulid($w('product'))])];

        yield 'DoctrineExternalItemRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineExternalItemRepository::class)->get(self::ulid($w('item')))];
        yield 'DoctrineExternalItemRepository::ofService' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineExternalItemRepository::class)->ofService('etsy')];
        yield 'DoctrineExternalItemRepository::unlinkedCount' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineExternalItemRepository::class)->unlinkedCount('etsy')];
        yield 'DoctrineExternalItemRepository::linkedTo' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineExternalItemRepository::class)->linkedTo(self::ulid($w('product')))];

        yield 'DoctrineGabaritRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineGabaritRepository::class)->get(self::ulid($w('gabarit')))];
        yield 'DoctrineGabaritRepository::all' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineGabaritRepository::class)->all()];
        yield 'DoctrineGabaritRepository::ofType' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineGabaritRepository::class)->ofType(self::reference($c, ProductType::class, $w('type')))];

        yield 'DoctrineDesignCollectionRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignCollectionRepository::class)->get(self::ulid($w('collection')))];
        yield 'DoctrineDesignCollectionRepository::findByIds' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignCollectionRepository::class)->findByIds([self::ulid($w('collection'))])];
        yield 'DoctrineDesignCollectionRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignCollectionRepository::class)->all()];
        yield 'DoctrineDesignRepository::get' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignRepository::class)->get(self::ulid($w('design')))];
        yield 'DoctrineDesignRepository::findByIds' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignRepository::class)->findByIds([self::ulid($w('design'))])];
        yield 'DoctrineDesignRepository::inCollection' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignRepository::class)->inCollection(self::ulid($w('collection')))];
        yield 'DoctrineDesignRepository::countInCollections' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignRepository::class)->countInCollections([self::ulid($w('collection'))])];
        yield 'DoctrineDesignRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignRepository::class)->all()];
        yield 'DoctrineGabaritRepository::findByName' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineGabaritRepository::class)->findByName('Affiche')];
        yield 'DoctrineDiscountRuleRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDiscountRuleRepository::class)->get(self::ulid($w('rule')))];
        yield 'DoctrineDiscountRuleRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDiscountRuleRepository::class)->all()];
        yield 'DoctrineDiscountRuleRepository::targeting' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDiscountRuleRepository::class)->targeting([self::ulid($w('product'))])];
        yield 'DoctrineEventRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineEventRepository::class)->get(self::ulid($w('event')))];
        yield 'DoctrineEventRepository::findByIds' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineEventRepository::class)->findByIds([self::ulid($w('event'))])];
        yield 'DoctrineEventRepository::findCovering' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineEventRepository::class)->findCovering(new \DateTimeImmutable('2030-03-14 12:00'))];
        yield 'DoctrineEventRepository::findOverlapping' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineEventRepository::class)->findOverlapping(DateRange::year(2030))];
        yield 'DoctrineEventRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineEventRepository::class)->all()];
        yield 'DoctrineEventRepository::notOverOn' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineEventRepository::class)->notOverOn(new \DateTimeImmutable('2030-01-01'))];
        yield 'DbalStockedCatalogue::pricedOn' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DbalStockedCatalogue::class)->pricedOn(null)];
        yield 'DoctrineServiceConnectionRepository::find' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineServiceConnectionRepository::class)->find('sumup')];
        yield 'DoctrineServiceConnectionRepository::get' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineServiceConnectionRepository::class)->get('sumup')];
        yield 'DoctrineServiceConnectionRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineServiceConnectionRepository::class)->all()];
        yield 'DoctrineOrderCounts::countWithoutEventOn' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderCounts::class)->countWithoutEventOn(self::ulid($w('channel')))];
        yield 'DoctrineOrderCounts::countOutside' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderCounts::class)->countOutside(self::ulid($w('event')), DateRange::fromDates(new \DateTimeImmutable('2030-03-20'), new \DateTimeImmutable('2030-03-21')))];
        yield 'DoctrineOrderRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderRepository::class)->get(self::ulid($w('order')))];
        yield 'DoctrineOrderRepository::getMany' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderRepository::class)->getMany([self::ulid($w('order'))])];
        yield 'DoctrineOrderRepository::selling' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderRepository::class)->selling(self::ulid($w('product')))];
        yield 'DoctrineOrderRepository::missingCostsOf' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderRepository::class)->missingCostsOf([self::ulid($w('free'))])];
        yield 'DoctrineOrderRepository::sells' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderRepository::class)->sells(self::ulid($w('product')))];
        yield 'DoctrineOrderRepository::using' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderRepository::class)->using(self::ulid($w('sleeve')))];
        yield 'DoctrineOrderRepository::withRuleDiscounts' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderRepository::class)->withRuleDiscounts()];
        yield 'DoctrineOrderSummaries::list' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderSummaries::class)->list()];
        yield 'DoctrineReleaseRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineReleaseRepository::class)->get(self::ulid($w('release')))];
        yield 'DoctrineReleaseRepository::ofCollection' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineReleaseRepository::class)->ofCollection(self::ulid($w('collection')))];
        yield 'DoctrineReleaseRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineReleaseRepository::class)->all()];
        yield 'DoctrineReleaseRepository::ofEvent' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineReleaseRepository::class)->ofEvent(self::ulid($w('event')))];
        yield 'DoctrineRestockRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineRestockRepository::class)->get(self::ulid($w('restock')))];
        yield 'DoctrineRestockRepository::notPastOn' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineRestockRepository::class)->notPastOn(new \DateTimeImmutable('2030-01-01'))];
        yield 'DoctrineRestockRepository::ofEvent' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineRestockRepository::class)->ofEvent(self::ulid($w('event')))];
        yield 'DoctrineRestockRepository::linkedTo' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineRestockRepository::class)->linkedTo(self::ulid($w('supplierOrder')))];
        yield 'DoctrineProductRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductRepository::class)->get(self::ulid($w('product')))];
        yield 'DoctrineProductRepository::getMany' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductRepository::class)->getMany([self::ulid($w('product'))])];
        yield 'DoctrineProductRepository::find' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductRepository::class)->find(self::ulid($w('product')))];
        yield 'DoctrineProductRepository::findByReference' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductRepository::class)->findByReference('FOR')];
        yield 'DoctrineProductRepository::findByIds' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductRepository::class)->findByIds([self::ulid($w('product'))])];
        yield 'DoctrineProductRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductRepository::class)->all()];
        yield 'DoctrineProductRepository::catalogue' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductRepository::class)->catalogue()];
        yield 'DoctrineProductRepository::articles' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductRepository::class)->articles()];
        yield 'DoctrineProductTypeRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductTypeRepository::class)->get(self::ulid($w('type')))];
        yield 'DoctrineProductTypeRepository::findByName' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductTypeRepository::class)->findByName('Print')];
        yield 'DoctrineProductTypeRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductTypeRepository::class)->all()];
        yield 'DoctrineSupplierOrderRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSupplierOrderRepository::class)->get(self::ulid($w('supplierOrder')))];
        yield 'DoctrineSupplierOrderRepository::findByIds' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSupplierOrderRepository::class)->findByIds([self::ulid($w('supplierOrder'))])];
        yield 'DoctrineSupplierOrderRepository::listing' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSupplierOrderRepository::class)->listing(self::ulid($w('product')))];
        yield 'DoctrineSupplierOrderRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSupplierOrderRepository::class)->all()];
        yield 'DoctrineSupplierRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSupplierRepository::class)->get(self::ulid($w('supplier')))];
        yield 'DoctrineSupplierRepository::findByIds' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSupplierRepository::class)->findByIds([self::ulid($w('supplier'))])];
        yield 'DoctrineSupplierRepository::findByName' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSupplierRepository::class)->findByName('Imprimerie')];
        yield 'DoctrineSupplierRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSupplierRepository::class)->all()];
        yield 'DoctrineProductSalesLedger::ofEvent' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductSalesLedger::class)->ofEvent(self::ulid($w('event')))];
        yield 'DoctrineProductSalesLedger::within' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductSalesLedger::class)->within(DateRange::year(2030))];
        yield 'DoctrineProductSalesLedger::ofProduct' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductSalesLedger::class)->ofProduct(self::ulid($w('product')))];
        yield 'DoctrineReportedProducts::articles' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineReportedProducts::class)->articles()];
        yield 'DoctrineSalesCalendar::days' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSalesCalendar::class)->days(DateRange::year(2030))];
        yield 'DoctrineSalesCalendar::unitsByEvent' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSalesCalendar::class)->unitsByEvent(DateRange::year(2030))];
        yield 'DoctrineSalesLedger::totalsByEvent' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSalesLedger::class)->totalsByEvent()];
        yield 'DoctrineSalesLedger::totalsByMonth' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSalesLedger::class)->totalsByMonth()];
        yield 'DoctrineSalesLedger::turnoverByMonthAndPayment' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSalesLedger::class)->turnoverByMonthAndPayment()];
        yield 'DoctrineSalesLedger::firstSaleAt' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSalesLedger::class)->firstSaleAt()];
        yield 'DoctrineSalesLedger::lastSaleAt' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSalesLedger::class)->lastSaleAt()];
        yield 'DoctrineSalesChannelRepository::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSalesChannelRepository::class)->get(self::ulid($w('channel')))];
        yield 'DoctrineSalesChannelRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => array_filter($c->get(DoctrineSalesChannelRepository::class)->all(), static fn (SalesChannel $channel): bool => 'Boutique' === $channel->name())];
        yield 'DoctrineProductStockSettingRepository::ofProducts' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductStockSettingRepository::class)->ofProducts([self::ulid($w('product'))])];
        yield 'DoctrineProductStockSettingRepository::byProduct' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductStockSettingRepository::class)->byProduct()];
        yield 'DoctrineStockCheckRepository::get' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockCheckRepository::class)->get(self::ulid($w('check')))];
        yield 'DoctrineStockCheckRepository::ofEvent' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockCheckRepository::class)->ofEvent(self::ulid($w('event')))];
        yield 'DoctrineStockCheckRepository::countingProduct' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockCheckRepository::class)->countingProduct(self::ulid($w('product')))];
        yield 'DoctrineStockCheckRepository::withUnexplainedUnits' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockCheckRepository::class)->withUnexplainedUnits()];
        yield 'DoctrineStockCheckRepository::consumingSupplies' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockCheckRepository::class)->consumingSupplies()];
        yield 'DoctrineStockRepository::find' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockRepository::class)->find(self::ulid($w('product')), null)];
        yield 'DoctrineStockRepository::ofProduct' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockRepository::class)->ofProduct(self::ulid($w('product')))];
        yield 'DoctrineStockRepository::ofProducts' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockRepository::class)->ofProducts([self::ulid($w('product'))])];
        yield 'DoctrineStockRepository::receivedFrom' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockRepository::class)->receivedFrom(self::ulid($w('supplierOrder')))];
        yield 'DoctrineStockRepository::all' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockRepository::class)->all()];
        yield 'DoctrineStockRepository::byProduct' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockRepository::class)->byProduct()];
        yield 'DoctrineDesignCollectionRepository::byProduct' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineDesignCollectionRepository::class)->byProduct()];
        yield 'DoctrineDesignRepository::findByProduct' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignRepository::class)->findByProduct(self::ulid($w('declined')))];
        yield 'DoctrineDesignRepository::usingType' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignRepository::class)->usingType(self::reference($c, ProductType::class, $w('type')))];
        yield 'DoctrineDesignRepository::countDeclinedOn' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineDesignRepository::class)->countDeclinedOn(self::reference($c, Gabarit::class, $w('gabarit')))];
        yield 'DoctrineServiceConnectionRepository::storedTokenExpiry' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineServiceConnectionRepository::class)->storedTokenExpiry(self::reference($c, ServiceConnection::class, $w('connection')))];
        yield 'DoctrineOrderRepository::getByReference' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderRepository::class)->getByReference($w('orderReference'))];
        yield 'DoctrineOrderRepository::mergeCandidatesOf' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderRepository::class)->mergeCandidatesOf(self::reference($c, Order::class, $w('order')))];
        yield 'DoctrinePlanningSettingsRepository::current' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrinePlanningSettingsRepository::class)->current()];
        yield 'DoctrineReleaseRepository::ofDesign' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineReleaseRepository::class)->ofDesign(self::ulid($w('design')))];
        yield 'DoctrineProductRepository::ofType' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductRepository::class)->ofType(self::reference($c, ProductType::class, $w('type')))];
        yield 'DoctrineProductTypeRepository::codeExists' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineProductTypeRepository::class)->codeExists($w('typeCode'))];
        yield 'DoctrineReferenceFormatRepository::of' => ['owner', static fn (ContainerInterface $c): mixed => 'A-{number}' === $c->get(DoctrineReferenceFormatRepository::class)->of(ReferenceKind::Order)->template()->value];
        yield 'DoctrineReferenceFormatRepository::shown' => ['sql', static fn (ContainerInterface $c): mixed => 'A-{number}' === $c->get(DoctrineReferenceFormatRepository::class)->shown(ReferenceKind::Order)->template()->value];
        yield 'DoctrineReferencedItems::holds' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineOrderReferences::class)->holds($w('orderReference'))];
        yield 'DoctrineReferencedItems::count' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineOrderReferences::class)->count()];
        yield 'DoctrineReferencedItems::oldestFirst' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineOrderReferences::class)->oldestFirst()];
        yield 'DoctrineSalesLedger::totalsOfEvent' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineSalesLedger::class)->totalsOfEvent(self::ulid($w('event')))->orderCount];
        yield 'DoctrineSalesChannelRepository::linkedTo' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(DoctrineSalesChannelRepository::class)->linkedTo('etsy')];
        yield 'DoctrineSalesChannelRepository::main' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => self::ulid($w('mainChannel'))->equals($c->get(DoctrineSalesChannelRepository::class)->main()->id())];
        yield 'DoctrineStockRepository::for' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(DoctrineStockRepository::class)->for(self::reference($c, Product::class, $w('product')), null)->onHand()];
        yield 'WorkspaceScope::restrict' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(WorkspaceScope::class)->restrict($c->get(EntityManagerInterface::class)->createQueryBuilder()->select('p')->from(Product::class, 'p'), 'p')->getQuery()->getResult()];
        yield 'WorkspaceScope::findBy' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(WorkspaceScope::class)->findBy(Product::class)];
        yield 'WorkspaceScope::findOneBy' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(WorkspaceScope::class)->findOneBy(Product::class, ['reference' => 'FOR'])];
        yield 'WorkspaceScope::get' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(WorkspaceScope::class)->get(Product::class, self::ulid($w('product')), 'product')];
        yield 'WorkspaceScope::find' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(WorkspaceScope::class)->find(Product::class, self::ulid($w('product')))];
        yield 'WorkspaceScope::findByIds' => ['sql', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(WorkspaceScope::class)->findByIds(Product::class, [self::ulid($w('product'))])];
        yield 'WorkspaceScope::count' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(WorkspaceScope::class)->count(Product::class, [])];
        yield 'WorkspaceScope::namedIgnoringCase' => ['sql', static fn (ContainerInterface $c): mixed => $c->get(WorkspaceScope::class)->namedIgnoringCase(Product::class, 'forêt')];
        yield 'ListProductsHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(ListProductsHandler::class)()];
        yield 'ListProductTypesHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(ListProductTypesHandler::class)()];
        yield 'ListEventsHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(ListEventsHandler::class)()];
        yield 'ListOrdersHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(ListOrdersHandler::class)()];
        yield 'ListDiscountRulesHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(ListDiscountRulesHandler::class)()];
        yield 'GetEventHandler::__invoke' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(GetEventHandler::class)($w('event'))];
        yield 'GetOrderHandler::__invoke' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(GetOrderHandler::class)($w('order'))];
        yield 'CreateDiscountRuleHandler::__invoke' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Vol', 100, DiscountRules::product($w('product'), 2)))];
        yield 'ListChannelsHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => \in_array('Boutique', array_column($c->get(ListChannelsHandler::class)(), 'name'), true)];
        yield 'ListDesignsHandler::__invoke, collections' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(ListDesignsHandler::class)()->collections];
        yield 'ListDesignsHandler::__invoke, standalone designs' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(ListDesignsHandler::class)()->standalone];
        yield 'GetDesignHandler::__invoke' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(GetDesignHandler::class)($w('design'))];
        yield 'GetPlanningHandler::__invoke, releases' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetPlanningHandler::class)()->releases];
        yield 'GetPlanningHandler::__invoke, restocks' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetPlanningHandler::class)()->restocks];
        yield 'GetPlanningHandler::__invoke, events' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetPlanningHandler::class)()->events];
        yield 'ListStockChecksHandler::__invoke' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(ListStockChecksHandler::class)($w('event'))];
        yield 'GetChannelHandler::__invoke' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(GetChannelHandler::class)($w('channel'))];
        yield 'GetEventPreparationHandler::__invoke' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(GetEventPreparationHandler::class)($w('event'))];
        yield 'GetStockSheetHandler::__invoke' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(GetStockSheetHandler::class)($w('event'))];
        yield 'GetProductStockHandler::__invoke' => ['owner', static fn (ContainerInterface $c, Arranged $w): mixed => $c->get(GetProductStockHandler::class)($w('product'))];
        yield 'RestockHandler::__invoke' => ['owner', static function (ContainerInterface $c, Arranged $w): bool {
            $c->get(RestockHandler::class)(new Restock($w('product'), null, 1, 100));

            return true;
        }];
        yield 'GetDashboardHandler::__invoke, byYear' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetDashboardHandler::class)(2030)->byYear];
        yield 'GetDashboardHandler::__invoke, products' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetDashboardHandler::class)(2030)->products];
        yield 'GetDashboardHandler::__invoke, events' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetDashboardHandler::class)(2030)->events];
        yield 'GetDashboardHandler::__invoke, types' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetDashboardHandler::class)(2030)->types];
        yield 'GetProductsAnalysisHandler::__invoke, orders' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetProductsAnalysisHandler::class)('2030')->orders];
        yield 'GetProductsAnalysisHandler::__invoke, events' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetProductsAnalysisHandler::class)('2030')->events];
        yield 'GetProductsAnalysisHandler::__invoke, products' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetProductsAnalysisHandler::class)('2030')->products];
        yield 'GetProductsReportHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetProductsReportHandler::class)('2030')->products];
    }

    /**
     * @param \Closure(ContainerInterface, Arranged): mixed $read
     */
    private static function sees(\Closure $read, ContainerInterface $container, Arranged $world): bool
    {
        try {
            $result = $read($container, $world);
        } catch (NotFound) {
            return false;
        }

        return !\in_array($result, [null, [], 0, false, ''], true);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $entity
     *
     * @return T
     */
    private static function reference(ContainerInterface $container, string $entity, string $id): object
    {
        $reference = $container->get(EntityManagerInterface::class)->getReference($entity, self::ulid($id));
        self::assertInstanceOf($entity, $reference);

        return $reference;
    }

    private static function ulid(string $id): Ulid
    {
        return Ulid::fromString($id);
    }

    private static function arrangeInAtelierA(): Arranged
    {
        self::actAsMemberOf('Atelier A');
        $container = self::getContainer();
        $type = $container->get(CreateProductTypeHandler::class)('Print');
        $product = self::createProduct('Forêt', 1_500, 400, typeId: (string) $type->id(), reference: 'FOR');
        $free = self::createProduct('Bruyère', 800, typeId: (string) $type->id());
        $event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $rule = (string) $container->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('2 prints', 2_500, DiscountRules::product($product, 2)));
        $order = (string) $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 15:00'), [new RequestedLine($product, null, 1)]))->id();
        $sleeve = (string) $container->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, typeId: (string) $container->get(CreateProductTypeHandler::class)('Pochette')->id(), kind: ProductKind::Supply));
        $container->get(OfferSuppliesHandler::class)((string) $container->get(SalesChannelRepository::class)->main()->id(), [$sleeve]);
        $container->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([$order], [new RequestedLine($sleeve, null, 3)]));
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 16:00'), [new RequestedLine($product, null, 2)]));
        $channel = (string) $container->get(CreateChannelHandler::class)('Boutique', ChannelKind::Online, 'etsy');
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2031-06-01 10:00'), [new RequestedLine($free, null, 1)], channelId: $channel));
        $collection = (string) $container->get(CreateCollectionHandler::class)('Automne', null);
        $design = (string) $container->get(CreateDesignHandler::class)(new CreateDesign('Feuilles', $collection));
        $container->get(CreateDesignHandler::class)(new CreateDesign('Seule', null));
        $gabarit = (string) $container->get(CreateGabaritHandler::class)(new CreateGabarit('Affiche', (string) $type->id(), 2_000))->id();
        $container->get(DeclineDesignHandler::class)($design, $gabarit);
        $container->get(ValidateDesignHandler::class)($design);
        $container->get(PlanDesignReleaseHandler::class)(new PlanDesignRelease($design, null, $event, [new PlannedStep('Print', 2)]));
        $container->get(DefinePlanningSettingsHandler::class)(new DefinePlanningSettings([], 3));
        $release = (string) $container->get(PlanCollectionReleaseHandler::class)(new PlanCollectionRelease($collection, null, $event, [new PlannedStep('Print', 2)]));
        $supplier = (string) $container->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie'))->id();
        $restock = (string) $container->get(PlanRestockHandler::class)(new PlanRestock($supplier, null, $event, 5));
        $container->get(RestockHandler::class)(new Restock($product, null, 10, 5_000));
        $container->get(RestockHandler::class)(new Restock($sleeve, null, 10, 1_000));
        $check = (string) $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($event, [new CountedItem($product, null, 5), new CountedItem($sleeve, null, 0)]));
        $supplierOrder = (string) $container->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplier, new \DateTimeImmutable('2030-03-01'), [new PurchaseLine($product, null, 10, 300)], restockId: $restock));
        $lines = $container->get(GetSupplierOrderHandler::class)($supplierOrder)->lines;
        $container->get(ReceiveSupplierOrderHandler::class)($supplierOrder, [$lines[0]['id'] => 10]);
        $container->get(DeclarePeriodHandler::class)('2026-07');
        $container->get(ChangeReferenceFormatHandler::class)(new ChangeReferenceFormat(ReferenceKind::Order, 'A-{number}', false));
        ExternalSales::connect($container->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
        $container->get(ImportSalesHandler::class)('sumup');

        $customer = (string) $container->get(CreateCustomerHandler::class)(new CreateCustomer(CustomerKind::Private, 'Camille Roux', new ContactDetails(), new BillingAddress(), new BusinessDetails()))->id();
        $commission = (string) $container->get(CreateCommissionHandler::class)(new CreateCommission($customer, 'Portrait', new \DateTimeImmutable('2030-03-02'), null, [new CommissionItem('Portrait', 1, Money::cents(4_500))]))->id();

        $entityManager = $container->get(EntityManagerInterface::class);
        $workspace = $entityManager->getRepository(Workspace::class)->findOneBy(['name' => 'Atelier A']);
        self::assertInstanceOf(Workspace::class, $workspace);
        $linked = ExternalItem::seen($workspace, 'etsy', ExternalItem::keyOf('L1', null), 'L1', 'Listing', null, TestMoment::get());
        $linked->link(new ItemKey(self::ulid($product), null));
        $unlinked = ExternalItem::seen($workspace, 'etsy', ExternalItem::keyOf('L2', null), 'L2', 'Other listing', null, TestMoment::get());
        $entityManager->persist($linked);
        $entityManager->persist($unlinked);
        $entityManager->flush();
        $entityManager->getConnection()->executeStatement("UPDATE service_connection SET token_expires_at = '2030-01-01' WHERE service = 'sumup'");
        $declined = $entityManager->getConnection()->fetchOne('SELECT product_id FROM design_declination WHERE product_id IS NOT NULL');
        self::assertIsString($declined);
        $connection = $container->get(DoctrineServiceConnectionRepository::class)->get('sumup');
        $orderReference = $container->get(DoctrineOrderRepository::class)->get(self::ulid($order))->reference();
        $mainChannel = (string) $container->get(SalesChannelRepository::class)->main()->id();
        $entityManager->getConnection()->executeStatement('UPDATE "order" SET applied_discounts = ?::jsonb WHERE id = ?', [json_encode([['label' => '2 prints', 'ruleId' => $rule, 'amount' => 100]], \JSON_THROW_ON_ERROR), self::ulid($order)->toRfc4122()]);
        $entityManager->clear();

        return new Arranged([
            'type' => (string) $type->id(),
            'typeCode' => $type->code(),
            'item' => (string) $unlinked->id(),
            'connection' => (string) $connection->id(),
            'declined' => Ulid::fromString($declined)->toBase32(),
        ] + compact('orderReference', 'mainChannel', 'product', 'free', 'sleeve', 'rule', 'release', 'check', 'event', 'order', 'channel', 'collection', 'design', 'supplier', 'restock', 'supplierOrder', 'gabarit', 'customer', 'commission'));
    }
}
