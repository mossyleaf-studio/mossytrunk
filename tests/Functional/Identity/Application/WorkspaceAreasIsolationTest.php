<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Application;

use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\ListDesigns\ListDesignsHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Planning\Application\GetEventPreparation\GetEventPreparationHandler;
use App\Planning\Application\GetPlanning\GetPlanningHandler;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionRelease;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionReleaseHandler;
use App\Planning\Application\PlanRestock\PlanRestock;
use App\Planning\Application\PlanRestock\PlanRestockHandler;
use App\Planning\Domain\PlannedStep;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Reporting\Application\Dashboard\GetDashboard\GetDashboardHandler;
use App\Reporting\Application\ProductsAnalysis\GetProductsAnalysisHandler;
use App\Reporting\Application\ProductsReport\GetProductsReportHandler;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Application\GetChannel\GetChannelHandler;
use App\Sales\Application\ListChannels\ListChannelsHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\Exception\NotFound;
use App\Stock\Application\GetProductStock\GetProductStockHandler;
use App\Stock\Application\GetStockSheet\GetStockSheetHandler;
use App\Stock\Application\ListStockChecks\ListStockChecksHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WorkspaceAreasIsolationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $eventId;

    private string $productId;

    private string $channelId;

    private string $designId;

    protected function setUp(): void
    {
        self::actAsMemberOf('Atelier A');
        $container = self::getContainer();
        $type = $container->get(CreateProductTypeHandler::class)('Print');
        $this->productId = (string) self::createProduct('Forêt', 1_500, typeId: (string) $type->id());
        $this->eventId = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 15:00'), [new RequestedLine($this->productId, null, 1)]));
        $this->channelId = (string) $container->get(CreateChannelHandler::class)('Boutique', ChannelKind::Online, null);
        $collectionId = (string) $container->get(CreateCollectionHandler::class)('Automne', null);
        $this->designId = (string) $container->get(CreateDesignHandler::class)(new CreateDesign('Feuilles', $collectionId));
        $container->get(PlanCollectionReleaseHandler::class)(new PlanCollectionRelease($collectionId, null, $this->eventId, [new PlannedStep('Print', 2)]));
        $supplierId = (string) $container->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie'))->id();
        $container->get(PlanRestockHandler::class)(new PlanRestock($supplierId, null, $this->eventId, 5));
        $container->get(RestockHandler::class)(new Restock($this->productId, null, 10, 5_000));
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->productId, null, 9)]));
    }

    public function testTheWorkspaceThatOwnsTheDataSeesIt(): void
    {
        $container = self::getContainer();

        self::assertCount(2, $container->get(ListChannelsHandler::class)());
        self::assertCount(1, $container->get(ListDesignsHandler::class)()->collections);
        self::assertCount(1, $container->get(GetPlanningHandler::class)()->releases);
        self::assertCount(1, $container->get(GetPlanningHandler::class)()->restocks);
        self::assertCount(1, $container->get(ListStockChecksHandler::class)($this->eventId));
        self::assertCount(1, $container->get(GetProductStockHandler::class)($this->productId));
        self::assertCount(1, $container->get(GetDashboardHandler::class)(2030)->byYear);
        self::assertCount(1, $container->get(GetDashboardHandler::class)(2030)->products);
        self::assertCount(1, $container->get(GetProductsAnalysisHandler::class)('2030')->products);
        self::assertCount(1, $container->get(GetProductsReportHandler::class)('2030')->products);
    }

    public function testAnotherWorkspaceSeesNoChannelDesignPlanningOrStock(): void
    {
        self::actAsMemberOf('Atelier B');
        $container = self::getContainer();

        self::assertSame(['Marchés'], array_map(static fn ($channel): string => $channel->name, $container->get(ListChannelsHandler::class)()));
        $board = $container->get(ListDesignsHandler::class)();
        self::assertSame([], $board->collections);
        self::assertSame([], $board->standalone);
        $planning = $container->get(GetPlanningHandler::class)();
        self::assertSame([], $planning->releases);
        self::assertSame([], $planning->restocks);
        self::assertSame([], $planning->events);
        self::assertSame([], $container->get(ListStockChecksHandler::class)($this->eventId));
    }

    public function testAnotherWorkspaceCannotReachTheseAreasById(): void
    {
        self::actAsMemberOf('Atelier B');
        $container = self::getContainer();

        $this->assertNotFound(fn () => $container->get(GetChannelHandler::class)($this->channelId));
        $this->assertNotFound(fn () => $container->get(GetDesignHandler::class)($this->designId));
        $this->assertNotFound(fn () => $container->get(GetEventPreparationHandler::class)($this->eventId));
        $this->assertNotFound(fn () => $container->get(GetStockSheetHandler::class)($this->eventId));
        $this->assertNotFound(fn () => $container->get(GetProductStockHandler::class)($this->productId));
        $this->assertNotFound(fn () => $container->get(RestockHandler::class)(new Restock($this->productId, null, 1, 100)));
    }

    public function testAnotherWorkspaceHasEmptyReports(): void
    {
        self::actAsMemberOf('Atelier B');
        $container = self::getContainer();

        $dashboard = $container->get(GetDashboardHandler::class)(2030);
        self::assertSame([], $dashboard->byYear);
        self::assertSame([], $dashboard->products);
        self::assertSame([], $dashboard->events);
        self::assertSame([], $dashboard->types);
        $analysis = $container->get(GetProductsAnalysisHandler::class)('2030');
        self::assertSame(0, $analysis->orders);
        self::assertSame([], $analysis->events);
        self::assertSame([], $analysis->products);
        self::assertSame([], $container->get(GetProductsReportHandler::class)('2030')->products);
    }

    private function assertNotFound(callable $call): void
    {
        try {
            $call();
            self::fail('Expected NotFound.');
        } catch (NotFound) {
            $this->addToAssertionCount(1);
        }
    }
}
