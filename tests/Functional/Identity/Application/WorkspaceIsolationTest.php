<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Application;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Event\Application\GetEvent\GetEventHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProductTypes\ListProductTypesHandler;
use App\Reporting\Application\ListEvents\ListEventsHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WorkspaceIsolationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $eventId;

    private string $productId;

    private string $orderId;

    protected function setUp(): void
    {
        self::actAsMemberOf('Atelier A');
        $type = self::getContainer()->get(CreateProductTypeHandler::class)('Print');
        $this->productId = (string) self::createProduct('Forêt', 1_500, typeId: (string) $type->id());
        $this->eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('2 prints', 2_500, DiscountRules::product($this->productId, 2)));
        $this->orderId = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 15:00'), [new RequestedLine($this->productId, null, 1)]))->id();
    }

    public function testAnotherWorkspaceSeesNothing(): void
    {
        self::actAsMemberOf('Atelier B');

        self::assertSame([], self::getContainer()->get(ListProductsHandler::class)());
        self::assertSame([], self::getContainer()->get(ListProductTypesHandler::class)());
        self::assertSame([], self::getContainer()->get(ListEventsHandler::class)());
        self::assertSame([], self::getContainer()->get(ListOrdersHandler::class)());
        self::assertSame([], self::getContainer()->get(ListDiscountRulesHandler::class)());
    }

    public function testAnotherWorkspaceCannotReachDataById(): void
    {
        self::actAsMemberOf('Atelier B');

        $this->assertNotFound(fn () => self::getContainer()->get(GetEventHandler::class)($this->eventId));
        $this->assertNotFound(fn () => self::getContainer()->get(GetOrderHandler::class)($this->orderId));
        $this->assertNotFound(fn () => self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Vol', 100, DiscountRules::product($this->productId, 2))));
    }

    public function testNamesAndDatesAreOnlyUniqueWithinAWorkspace(): void
    {
        self::actAsMemberOf('Atelier B');

        $type = self::getContainer()->get(CreateProductTypeHandler::class)('Print');
        self::createProduct('Forêt', 1_500, typeId: (string) $type->id());
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));

        self::assertCount(1, self::getContainer()->get(ListProductTypesHandler::class)());
        self::assertSame(['Print Forêt'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'displayName'));
        self::assertCount(1, self::getContainer()->get(ListEventsHandler::class)());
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
