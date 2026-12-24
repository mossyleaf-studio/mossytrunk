<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reporting\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\DiscountRuleDefinition;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Basket;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Domain\Product;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Reporting\Application\ProductsReport\GetProductsReportHandler;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Money;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Ulid;

final class ProductReportsTest extends KernelTestCase
{
    use ActsAsUser;
    use ClockSensitiveTrait;
    use CreatesProducts;

    private string $print;
    private string $sticker;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $container = self::getContainer();
        $category = (string) $container->get(CreateCategoryHandler::class)('Print')->id();
        $this->print = self::createProduct('Forêt', 1_000, categoryId: $category);
        $this->sticker = self::createProduct('Mousse', 300, categoryId: (string) $container->get(CreateCategoryHandler::class)('Sticker')->id());
        $container->get(RestockHandler::class)(new Restock($this->print, null, 10, 4_000));
        $container->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition('2 prints pour 15 €', [DiscountRules::product($this->print, 2)], 'fixedPrice', 1_500, '2030-03-01', '2030-03-31'));
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-14')));
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($this->print, null, 2), new RequestedLine($this->sticker, null, 1)]));
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 15:00'), [new RequestedLine($this->sticker, null, 2)]));
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 16:00'), [new RequestedLine($this->print, null, 1)]));
    }

    public function testBestSellersRankTheRevenueAfterTheirShareOfDiscounts(): void
    {
        $report = self::getContainer()->get(GetProductsReportHandler::class)('2030');

        self::assertSame(['from' => '2030-01-01', 'to' => '2030-12-31'], ['from' => $report->period['from'], 'to' => $report->period['to']]);
        self::assertSame(
            [['Print Forêt', 3, 3_000, 2_500, 500, 7], ['Sticker Mousse', 3, 900, 900, 0, -3]],
            array_map(static fn (array $row): array => [$row['name'], $row['units'], $row['gross'], $row['revenue'], $row['discount'], $row['onHand']], $report->products),
        );
        self::assertSame([[1, 2, 2_000], [3, 0, 0]], array_map(static fn (array $row): array => [$row['fullPriceUnits'], $row['discountedUnits'], $row['discountedGross']], $report->products));
        self::assertSame([3_400, 2], [$report->totals['revenue'], $report->totals['discountedUnits']]);
    }

    public function testTheYearsToChooseAreTheCurrentOneAndThoseWithSales(): void
    {
        $container = self::getContainer();
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Marché', 'Lyon', new \DateTimeImmutable('2033-06-04'), new \DateTimeImmutable('2033-06-04')));
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2033-06-04 11:00'), [new RequestedLine($this->sticker, null, 1)]));

        $years = $container->get(GetProductsReportHandler::class)('2030')->years;

        self::assertSame([2033, 2030, (int) date('Y')], $years);
    }

    public function testTheOverviewSumsTheArticlesOfTheOpenOrdersAndComparesThemWithThePreviousPeriod(): void
    {
        self::mockTime('2031-01-15 12:00');
        $container = self::getContainer();
        $sleeve = $container->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, categoryId: (string) $container->get(CreateCategoryHandler::class)('Pochette')->id(), kind: ProductKind::Supply));
        $pochette = $container->get(ProductRepository::class)->get($sleeve);
        $place = $container->get(PlaceOrderHandler::class);
        foreach (['CMD-S1' => [$container->get(ProductRepository::class)->get(Ulid::fromString($this->sticker)), $pochette], 'CMD-S2' => [$pochette]] as $reference => $products) {
            $items = array_map(static fn (Product $product): OrderedItem => new OrderedItem($product->sellable(null)->at(Money::cents(300)), 1), $products);
            $container->get(EntityManagerInterface::class)->persist(Order::placeOn($reference, $container->get(SalesChannelRepository::class)->main()->id(), $container->get(WorkspaceContext::class)->current(), new \DateTimeImmutable('2030-03-14 17:00'), new Basket($items), []));
        }
        $container->get(EntityManagerInterface::class)->flush();
        $refunded = $place(new PlaceOrder(new \DateTimeImmutable('2030-03-14 18:00'), [new RequestedLine($this->print, null, 1)]));
        $container->get(RefundOrderHandler::class)((string) $refunded->id());
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2029-03-14'), new \DateTimeImmutable('2029-03-14')));
        $place(new PlaceOrder(new \DateTimeImmutable('2029-03-14 12:00'), [new RequestedLine($this->sticker, null, 2)]));

        $report = $container->get(GetProductsReportHandler::class)('2030');

        self::assertSame(
            ['units' => 7, 'discountedUnits' => 2, 'gross' => 4_200, 'revenue' => 3_700, 'discount' => 500, 'margin' => 2_500, 'orders' => 4, 'unknownCostRevenue' => 1_200],
            $report->totals,
        );
        self::assertSame(
            [['Print', 3, 2_500, 1_300], ['Sticker', 4, 1_200, 1_200]],
            array_map(static fn (array $category): array => [$category['name'], $category['units'], $category['revenue'], $category['margin']], $report->categories),
        );
        self::assertSame($report->totals['margin'], array_sum(array_column($report->products, 'margin')));
        self::assertSame(['from' => '2029-01-01', 'to' => '2029-12-31', 'orders' => 1, 'gross' => 600, 'revenue' => 600, 'discount' => 0, 'margin' => 600], $report->previous);
        self::assertNull($container->get(GetProductsReportHandler::class)('2029')->previous);
        self::assertNull($container->get(GetProductsReportHandler::class)('all')->previous);
    }
}
