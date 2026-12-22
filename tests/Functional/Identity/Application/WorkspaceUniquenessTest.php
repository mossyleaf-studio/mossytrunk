<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProductTypes\ListProductTypesHandler;
use App\Reporting\Application\ListEvents\ListEventsHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\WorkspaceFilters\ArrangesAtelierA;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WorkspaceUniquenessTest extends KernelTestCase
{
    use ActsAsUser;
    use ArrangesAtelierA;
    use CreatesProducts;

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
}
