<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Domain\OrderRepository;
use App\Order\Domain\OrderSupply;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Product\Domain\ProductRepository;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Purchasing\Domain\SupplierOrderLine;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Stock\Domain\StockCheckLine;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesCategories;
use App\Tests\Support\CreatesProducts;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class SavedLineLabelTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesCategories;
    use CreatesProducts;

    /**
     * @return iterable<string, array{class-string<StockCheckLine|OrderSupply|SupplierOrderLine>}>
     */
    public static function lines(): iterable
    {
        yield 'inventory' => [StockCheckLine::class];
        yield 'order supply' => [OrderSupply::class];
        yield 'supplier order' => [SupplierOrderLine::class];
    }

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    /**
     * @param class-string<StockCheckLine|OrderSupply|SupplierOrderLine> $line
     */
    #[DataProvider('lines')]
    public function testASavedLineFollowsTheVariantButKeepsTheProductName(string $line): void
    {
        $category = self::createCategory('Carte', ['vert' => 400]);
        $product = self::createProduct('Forêt', 400, variants: ['vert'], categoryId: $category);
        $this->record($product, 'vert');

        self::getContainer()->get(RenameCategoryVariantHandler::class)($category, 'vert', 'Bleu');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($product, 'Bois', 400, ['Bleu'], $category));

        self::assertSame('Carte Forêt — Bleu', $this->label($line));
    }

    /**
     * @param class-string<StockCheckLine|OrderSupply|SupplierOrderLine> $line
     */
    #[DataProvider('lines')]
    public function testASavedLineShowsTheFirstVariantOfItsProduct(string $line): void
    {
        $product = self::createProduct('Forêt', 400);
        $this->record($product, null);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($product, 'Forêt', 400, ['vert']));

        self::assertSame('Forêt — vert', $this->label($line));
    }

    private function record(string $productId, ?string $variant): void
    {
        $container = self::getContainer();
        $event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $supplier = (string) $container->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie'))->id();
        $container->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplier, new \DateTimeImmutable('2030-03-01'), [new PurchaseLine($productId, $variant, 1, 100)]));
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($event, [new CountedItem($productId, $variant, 1)]));
        $sold = $container->get(ProductRepository::class)->get(Ulid::fromString($productId));
        $order = $container->get(\App\Order\Application\PlaceOrder\PlaceOrderHandler::class)(new \App\Order\Application\PlaceOrder\PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new \App\Order\Application\RequestedLine($productId, $variant, 1)]))->id();
        $container->get(OrderRepository::class)->get($order)->supplySet()->add($sold->sellable($variant), 1, Money::zero());
        $container->get(Transaction::class)->saveChanges();
        $container->get(EntityManagerInterface::class)->clear();
    }

    /**
     * @param class-string<StockCheckLine|OrderSupply|SupplierOrderLine> $line
     */
    private function label(string $line): string
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->getRepository($line)->findAll()[0]->label();
    }
}
