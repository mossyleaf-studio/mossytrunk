<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Design\Application\AdjustDeclination\AdjustDeclination;
use App\Design\Application\AdjustDeclination\AdjustDeclinationHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\CreateGabarit\CreateGabarit;
use App\Design\Application\CreateGabarit\CreateGabaritHandler;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\ListGabarits\ListGabaritsHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RecomputeOrderCharges\RecomputeOrderChargesHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProductTypes\ListProductTypesHandler;
use App\Product\Application\UpdateProductType\UpdateProductTypeHandler;
use App\Product\Application\Variants\RenameTypeVariantHandler;
use App\Product\Domain\Exception\DuplicateTypeVariant;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\ProductKind;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\GetSupplierOrder\GetSupplierOrderHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\SalesChannelRepository;
use App\Stock\Application\GetProductStock\GetProductStockHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\DomainExceptions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class TypeVariantsTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $print;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $this->print = (string) self::getContainer()->get(CreateProductTypeHandler::class)('Print', variants: ['A4', 'A3'])->id();
    }

    public function testATypeIsCreatedWithItsVariantsAndHowItNamesProducts(): void
    {
        self::getContainer()->get(CreateProductTypeHandler::class)('Original', variants: ['Encadré', 'Nu'], prefixesNames: false);

        $types = array_column(self::getContainer()->get(ListProductTypesHandler::class)(), null, 'name');

        self::assertSame([['Encadré', 'Nu'], false], [$types['Original']->variants, $types['Original']->prefixesNames]);
        self::assertSame([['A4', 'A3'], true], [$types['Print']->variants, $types['Print']->prefixesNames]);
    }

    public function testRenamingAVariantRenamesItEverywhereItIsUsedByTheType(): void
    {
        $forest = self::createProduct('Forêt', 1_500, 300, ['A4', 'A3'], $this->print);
        $shirt = self::createProduct('T-shirt', 2_000, 800, ['A4'], (string) self::getContainer()->get(CreateProductTypeHandler::class)('T-shirt')->id());
        $gabarit = (string) self::getContainer()->get(CreateGabaritHandler::class)(new CreateGabarit('Tirage', $this->print, 1_500, ['A4', 'A3']))->id();
        $design = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Rivière', null, null, [$gabarit]));
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice(
            'A4',
            2_500,
            DiscountRules::type($this->print, 1, 'A4'),
            DiscountRules::product($forest, 1, 'A4'),
        ));
        self::getContainer()->get(RestockHandler::class)(new Restock($forest, 'A4', 5, 1_500));
        self::getContainer()->get(RestockHandler::class)(new Restock($shirt, 'A4', 2, 1_600));
        $order = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($forest, 'A4', 1)]))->id();
        $supplier = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $supplierOrder = (string) self::getContainer()->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplier, new \DateTimeImmutable('2030-03-01'), [new PurchaseLine($forest, 'A4', 10, 2_000)]));

        self::getContainer()->get(RenameTypeVariantHandler::class)($this->print, 'a4', ' Grand ');
        self::getContainer()->get('doctrine')->getManager()->clear();

        $types = array_column(self::getContainer()->get(ListProductTypesHandler::class)(), 'variants', 'name');
        self::assertSame(['Grand', 'A3'], $types['Print']);
        self::assertSame(['A4'], $types['T-shirt'], 'another type keeps its variant');
        $products = array_column(self::getContainer()->get(ListProductsHandler::class)(), 'variants', 'name');
        self::assertSame(['Grand', 'A3'], $products['Forêt']);
        self::assertSame(['A4'], $products['T-shirt']);
        self::assertSame(['Grand', 'A3'], self::getContainer()->get(ListGabaritsHandler::class)()[0]->variants);
        $declination = self::getContainer()->get(GetDesignHandler::class)($design)->declinations[0];
        self::assertSame(['Grand', 'A3'], $declination['variants']);
        self::assertSame(['id' => $gabarit, 'name' => 'Tirage', 'typeId' => $this->print, 'typeName' => 'Print', 'prefixesNames' => true], $declination['gabarit']);
        self::assertSame(['Print · Grand', 'Print Forêt · Grand'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
        self::assertSame(['Grand' => 4, 'A3' => 0], self::stock($forest));
        self::assertSame(['A4' => 2], self::stock($shirt));
        self::assertSame(['Print Forêt — Grand'], array_column(self::getContainer()->get(GetOrderHandler::class)($order)->lines, 'label'));
        self::assertSame(['Grand'], array_column(self::getContainer()->get(GetSupplierOrderHandler::class)($supplierOrder)->lines, 'variant'));
    }

    public function testRenamingAVariantRenamesTheSuppliesUsedByOrders(): void
    {
        $container = self::getContainer();
        $sleeve = (string) $container->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, ['A4', 'A3'], $this->print, kind: ProductKind::Supply));
        $container->get(RestockHandler::class)(new Restock($sleeve, 'A4', 10, 50));
        $container->get(OfferSuppliesHandler::class)((string) $container->get(SalesChannelRepository::class)->main()->id(), [$sleeve]);
        $sticker = self::createProduct('Sticker', 400);
        $order = (string) $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($sticker, null, 1)]))->id();
        $container->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([$order], [new RequestedLine($sleeve, 'A4', 2)]));

        $container->get(RenameTypeVariantHandler::class)($this->print, 'a4', 'Grand');

        $variants = $container->get(EntityManagerInterface::class)->getConnection()->fetchFirstColumn('SELECT variant FROM order_supply WHERE order_id = :order', ['order' => Ulid::fromString($order)->toRfc4122()]);
        self::assertSame(['Grand'], $variants);
        self::assertSame(['Grand'], $container->get(EntityManagerInterface::class)->getConnection()->fetchFirstColumn("SELECT takings #>> '{0,item,variant}' FROM order_supply WHERE order_id = :order", ['order' => Ulid::fromString($order)->toRfc4122()]));
    }

    public function testRenamingAVariantRenamesTheItemOfTheTakingsAndOfTheMovesOfAnInventoryLine(): void
    {
        $container = self::getContainer();
        $forest = self::createProduct('Forêt', 1_500, 300, ['A4', 'A3'], $this->print);
        $container->get(RestockHandler::class)(new Restock($forest, 'A4', 5, 1_500));
        $order = (string) $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($forest, 'A4', 1)]))->id();
        $event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Autre salon', 'Lille', new \DateTimeImmutable('2030-04-14'), new \DateTimeImmutable('2030-04-15')));
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($event, [new CountedItem($forest, 'A4', 3)]));
        $connection = $container->get(EntityManagerInterface::class)->getConnection();
        $connection->executeStatement('UPDATE stock_check_line SET moves = ?', [json_encode([['productId' => Ulid::fromString($forest)->toRfc4122(), 'variant' => 'A4', 'at' => (new Ulid())->toRfc4122()]], JSON_THROW_ON_ERROR)]);

        $container->get(RenameTypeVariantHandler::class)($this->print, 'a4', 'Grand');

        self::assertSame(['Grand'], $connection->fetchFirstColumn("SELECT takings #>> '{0,item,variant}' FROM order_line WHERE order_id = :order", ['order' => Ulid::fromString($order)->toRfc4122()]));
        self::assertSame(['Grand'], $connection->fetchFirstColumn("SELECT moves #>> '{0,variant}' FROM stock_check_line"));
    }

    public function testARenamedVariantKeepsSellingWithItsDiscount(): void
    {
        $forest = self::createProduct('Forêt', 1_500, 300, ['A4', 'A3'], $this->print);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('A4 à 10 €', 1_000, DiscountRules::type($this->print, 1, 'A4')));

        self::getContainer()->get(RenameTypeVariantHandler::class)($this->print, 'A4', 'Grand');
        self::getContainer()->get('doctrine')->getManager()->clear();
        $order = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($forest, 'grand', 1), new RequestedLine($forest, 'A3', 1)]))->id();

        self::assertSame(2_500, self::getContainer()->get(GetOrderHandler::class)($order)->total);
    }

    public function testRenamingAVariantKeepsTheOrderLinesDiscountSharesOfItsRuleDiscounts(): void
    {
        $forest = self::createProduct('Forêt', 1_500, 300, ['A4', 'A3'], $this->print);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('A4 à 10 €', 1_000, DiscountRules::type($this->print, 1, 'A4')));
        $order = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($forest, 'A4', 1), new RequestedLine($forest, 'A3', 1)]))->id();
        $before = self::discountShares($order);

        self::getContainer()->get(RenameTypeVariantHandler::class)($this->print, 'a4', 'Grand');
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::getContainer()->get(RecomputeOrderChargesHandler::class)([$order]);

        self::assertEquals(['A4' => 500, 'A3' => 0], $before);
        self::assertEquals(['Grand' => 500, 'A3' => 0], self::discountShares($order));
    }

    public function testAVariantCannotBeRenamedAsAnotherOneOfTheType(): void
    {
        self::createProduct('Forêt', 1_500, 300, ['A4', 'A3'], $this->print);

        DomainExceptions::assertThrown(new DuplicateTypeVariant('a3'), fn () => self::getContainer()->get(RenameTypeVariantHandler::class)($this->print, 'A4', 'a3'));
        self::getContainer()->get('doctrine')->getManager()->clear();

        self::assertSame(['A4', 'A3'], self::getContainer()->get(ListProductTypesHandler::class)()[0]->variants);
        self::assertSame(['A4', 'A3'], self::getContainer()->get(ListProductsHandler::class)()[0]->variants);
    }

    public function testVariantsAreReorderedAndUnusedOnesDropped(): void
    {
        self::createProduct('Forêt', 1_500, 300, ['A4'], $this->print);
        $update = self::getContainer()->get(UpdateProductTypeHandler::class);

        $update($this->print, 'Print', '#5b7f3a', variants: ['A5', 'A4', 'A3']);
        $update($this->print, 'Print', '#5b7f3a', variants: ['A4', 'A5'], prefixesNames: false);
        self::getContainer()->get('doctrine')->getManager()->clear();

        $type = self::getContainer()->get(ListProductTypesHandler::class)()[0];
        self::assertSame([['A4', 'A5'], false], [$type->variants, $type->prefixesNames]);
        self::assertSame('Forêt', self::getContainer()->get(ListProductsHandler::class)()[0]->displayName);
    }

    public function testAVariantStillUsedCannotBeDropped(): void
    {
        $card = (string) self::getContainer()->get(CreateProductTypeHandler::class)('Carte', variants: ['A6', 'A5', 'Carré', 'Rond', 'A4'])->id();
        $gabarit = (string) self::getContainer()->get(CreateGabaritHandler::class)(new CreateGabarit('Carte postale', $card, 250, ['A6']))->id();
        $design = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Rivière', null, null, [$gabarit]));
        $declination = self::getContainer()->get(GetDesignHandler::class)($design)->declinations[0]['id'];
        self::getContainer()->get(AdjustDeclinationHandler::class)(new AdjustDeclination($design, $declination, 'Rivière', 250, ['A5']));
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Cartes carrées', 1_000, DiscountRules::type($card, 2, 'Carré')));
        self::createProduct('Forêt', 250, 50, ['A4'], $card);
        $update = self::getContainer()->get(UpdateProductTypeHandler::class);

        DomainExceptions::assertThrown(new VariantInUse('A6'), static fn () => $update($card, 'Carte', '#5b7f3a', variants: ['A5', 'Carré', 'Rond', 'A4']));
        DomainExceptions::assertThrown(new VariantInUse('A5'), static fn () => $update($card, 'Carte', '#5b7f3a', variants: ['A6', 'Carré', 'Rond', 'A4']));
        DomainExceptions::assertThrown(new VariantInUse('Carré'), static fn () => $update($card, 'Carte', '#5b7f3a', variants: ['A6', 'A5', 'Rond', 'A4']));
        DomainExceptions::assertThrown(new VariantInUse('A4'), static fn () => $update($card, 'Carte', '#5b7f3a', variants: ['A6', 'A5', 'Carré', 'Rond']));

        $update($card, 'Carte', '#5b7f3a', variants: ['a4', 'Carré', 'A5', 'A6']);
        self::getContainer()->get('doctrine')->getManager()->clear();

        self::assertSame(['a4', 'Carré', 'A5', 'A6'], array_column(self::getContainer()->get(ListProductTypesHandler::class)(), 'variants', 'name')['Carte']);
    }

    /**
     * @return array<string, int>
     */
    private static function discountShares(string $orderId): array
    {
        $rows = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAllKeyValue('SELECT variant, discount_cents FROM order_line WHERE order_id = :order', ['order' => Ulid::fromString($orderId)->toRfc4122()]);

        $shares = [];
        foreach ($rows as $variant => $cents) {
            self::assertIsInt($cents);
            $shares[(string) $variant] = $cents;
        }

        return $shares;
    }

    /**
     * @return array<string, int>
     */
    private static function stock(string $productId): array
    {
        $stock = [];
        foreach (self::getContainer()->get(GetProductStockHandler::class)($productId) as $item) {
            $stock[(string) $item->variant] = $item->onHand;
        }

        return $stock;
    }
}
