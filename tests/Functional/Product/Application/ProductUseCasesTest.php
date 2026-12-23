<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\Exception\ReferenceAlreadyUsed;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class ProductUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testCreateThenListProducts(): void
    {
        $create = self::getContainer()->get(CreateProductHandler::class);
        self::createProduct('Aquarelle', 5_000);
        self::createProduct('T-shirt', 2_000, 800, ['S', 'M']);

        $products = self::getContainer()->get(ListProductsHandler::class)();

        self::assertCount(2, $products);
        self::assertSame('Aquarelle', $products[0]->name);
        self::assertSame(0, $products[0]->buyingPrice);
        self::assertSame(['S', 'M'], $products[1]->variants);
    }

    public function testProductsShowTheirSalesOfTheCurrentYear(): void
    {
        $container = self::getContainer();
        self::createProduct('Zine', 1_000);
        $print = (string) self::createProduct('Print', 1_500, 300, ['A4', 'A3']);
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon 2027', 'Lyon', new \DateTimeImmutable('2027-03-06'), new \DateTimeImmutable('2027-03-06')));
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon 2028', 'Lyon', new \DateTimeImmutable('2028-03-04'), new \DateTimeImmutable('2028-03-04')));
        $place = $container->get(PlaceOrderHandler::class);
        $place(new PlaceOrder(new \DateTimeImmutable('2027-03-06 12:00'), [new RequestedLine($print, 'A4', 2), new RequestedLine($print, 'A3', 1)]));
        $place(new PlaceOrder(new \DateTimeImmutable('2028-03-04 12:00'), [new RequestedLine($print, 'A4', 5)]));
        $container->get('doctrine')->getManager()->clear();

        self::mockTime('2027-06-01 10:00');
        $products = array_column($container->get(ListProductsHandler::class)(), null, 'name');

        self::assertSame(2027, $products['Print']->salesYear);
        self::assertSame(3, $products['Print']->unitsSold);
        self::assertSame(4_500, $products['Print']->sales);
        self::assertSame(0, $products['Zine']->unitsSold);
    }

    public function testReferenceIsGeneratedFromCategoryAndNameAndMadeUnique(): void
    {
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print')->id();
        $create = self::getContainer()->get(CreateProductHandler::class);
        self::createProduct('Forêt', 1_500, categoryId: $print);
        self::createProduct('Forêt', 1_500, categoryId: $print);
        self::createProduct('Clairière', 12_000);

        $references = array_column(self::getContainer()->get(ListProductsHandler::class)(), 'reference', 'displayName');

        self::assertSame('MIS-CLA', $references['Clairière']);
        self::assertEqualsCanonicalizing(['MIS-CLA', 'PRI-FOR', 'PRI-FOR-2'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'reference'));
    }

    public function testReferenceIsChosenAtCreationAndChangedLater(): void
    {
        $create = self::getContainer()->get(CreateProductHandler::class);
        $id = $create(new CreateProduct('Forêt', 1_500, reference: 'FORET-A4'));

        self::assertSame('FORET-A4', self::getContainer()->get(ListProductsHandler::class)()[0]->reference);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct((string) $id, 'Forêt', 1_500, [], reference: 'FORET-A3'));
        self::getContainer()->get('doctrine')->getManager()->clear();

        self::assertSame('FORET-A3', self::getContainer()->get(ListProductsHandler::class)()[0]->reference);
    }

    public function testReferenceIsUnique(): void
    {
        $create = self::getContainer()->get(CreateProductHandler::class);
        $create(new CreateProduct('Forêt', 1_500, reference: 'FORET'));
        $river = $create(new CreateProduct('Rivière', 1_500));

        try {
            $create(new CreateProduct('Forêt bis', 1_500, reference: 'FORET'));
            self::fail('a used reference is refused at creation');
        } catch (ReferenceAlreadyUsed) {
        }

        $this->expectException(ReferenceAlreadyUsed::class);
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct((string) $river, 'Rivière', 1_500, [], reference: 'FORET'));
    }

    public function testUpdateKeepsTheReference(): void
    {
        $id = self::createProduct('T-shirt', 2_000, 900, ['S']);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct((string) $id, 'T-shirt bio', 2_500, ['S', 'M']));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $product = self::getContainer()->get(ListProductsHandler::class)()[0];
        self::assertSame('MIS-TSH', $product->reference);
        self::assertSame('T-shirt bio', $product->name);
        self::assertSame(2_500, $product->sellingPrice);
        self::assertSame(900, $product->buyingPrice, 'editing a product never changes its buying price');
        self::assertSame(['S', 'M'], $product->variants);
    }

    public function testRetypingOffersTheVariantsToTheNewCategoryOnly(): void
    {
        $create = self::getContainer()->get(CreateCategoryHandler::class);
        $print = $create('Print', variants: ['A4', 'A3']);
        $shirt = $create('T-shirt', variants: ['L']);
        $id = self::createProduct('Forêt', 1_500, categoryId: (string) $print->id(), variants: ['A4']);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($id, 'Forêt', 1_500, ['S', 'M'], (string) $shirt->id()));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $categories = self::getContainer()->get(CategoryRepository::class);
        self::assertSame(['A4', 'A3'], $categories->get($print->id())->variants());
        self::assertSame(['L', 'S', 'M'], $categories->get($shirt->id())->variants());
    }
}
