<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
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

        $category = $container->get(CreateCategoryHandler::class)('Print');
        self::createProduct('Forêt', 1_500, categoryId: (string) $category->id());
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));

        self::assertCount(1, $container->get(ListCategoriesHandler::class)());
        self::assertSame(['Print Forêt'], array_column($container->get(ListProductsHandler::class)(), 'displayName'));
        self::assertCount(1, $container->get(ListEventsHandler::class)());
    }
}
