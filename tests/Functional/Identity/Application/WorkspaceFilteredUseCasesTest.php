<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Application;

use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\ListDesigns\ListDesignsHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Event\Application\GetEvent\GetEventHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Planning\Application\GetEventPreparation\GetEventPreparationHandler;
use App\Planning\Application\GetPlanning\GetPlanningHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Reporting\Application\Dashboard\GetDashboard\GetDashboardHandler;
use App\Reporting\Application\ListEvents\ListEventsHandler;
use App\Reporting\Application\ProductsAnalysis\GetProductsAnalysisHandler;
use App\Reporting\Application\ProductsReport\GetProductsReportHandler;
use App\Sales\Application\GetChannel\GetChannelHandler;
use App\Sales\Application\ListChannels\ListChannelsHandler;
use App\Stock\Application\GetProductStock\GetProductStockHandler;
use App\Stock\Application\GetStockSheet\GetStockSheetHandler;
use App\Stock\Application\ListStockChecks\ListStockChecksHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\WorkspaceFilters\Arranged;
use App\Tests\Support\WorkspaceFilters\ArrangesAtelierA;
use App\Tests\Support\WorkspaceFilters\AssertsReaderFiltered;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class WorkspaceFilteredUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use ArrangesAtelierA;
    use AssertsReaderFiltered;
    use CreatesProducts;

    /**
     * @return iterable<string, array{string, \Closure}>
     */
    public static function readers(): iterable
    {
        yield 'ListProductsHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(ListProductsHandler::class)()];
        yield 'ListCategoriesHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(ListCategoriesHandler::class)()];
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
        yield 'GetPlanningHandler::__invoke, commissions' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetPlanningHandler::class)()->commissions];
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
        yield 'GetDashboardHandler::__invoke, types' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetDashboardHandler::class)(2030)->categories];
        yield 'GetProductsAnalysisHandler::__invoke, orders' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetProductsAnalysisHandler::class)('2030')->orders];
        yield 'GetProductsAnalysisHandler::__invoke, events' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetProductsAnalysisHandler::class)('2030')->events];
        yield 'GetProductsAnalysisHandler::__invoke, products' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetProductsAnalysisHandler::class)('2030')->products];
        yield 'GetProductsReportHandler::__invoke' => ['owner', static fn (ContainerInterface $c): mixed => $c->get(GetProductsReportHandler::class)('2030')->products];
    }
}
