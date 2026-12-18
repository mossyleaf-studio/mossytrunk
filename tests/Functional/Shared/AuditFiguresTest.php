<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared;

use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Order\Domain\PaymentMethod;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\Money;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class AuditFiguresTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private const WORKSPACE = 'Audit Atelier';

    private string $sticker;
    private string $shirt;
    private string $pin;
    private Order $placed;
    private Order $imported;

    protected function setUp(): void
    {
        self::actAsMemberOf(self::WORKSPACE);
        $container = self::getContainer();
        $event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $this->sticker = self::createProduct('Sticker', 400);
        $this->pin = self::createProduct('Pin', 300);
        $mug = self::createProduct('Mug', 500);
        $sleeve = (string) $container->get(CreateProductHandler::class)(new CreateProduct('Sleeve', 0, kind: ProductKind::Supply));
        $this->shirt = self::createProduct('Shirt', 2_000, variants: ['S', 'M']);
        $restock = $container->get(RestockHandler::class);
        $restock(new Restock($this->sticker, null, 10, 500));
        $restock(new Restock($this->shirt, 'M', 5, 1_000));
        $restock(new Restock($this->pin, null, 10, 100));
        $restock(new Restock($sleeve, null, 100, 500));
        $container->get(OfferSuppliesHandler::class)((string) $container->get(SalesChannelRepository::class)->main()->id(), [$sleeve]);
        $container->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('3 Stickers', 1_000, DiscountRules::product($this->sticker, 3)));

        $place = $container->get(PlaceOrderHandler::class);
        $this->placed = $place(new PlaceOrder(new \DateTimeImmutable('2026-07-10 15:00'), [new RequestedLine($this->sticker, null, 3), new RequestedLine($this->shirt, 'M', 1)]));
        $container->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([(string) $this->placed->id()], [new RequestedLine($sleeve, null, 2)]));
        $refunded = $place(new PlaceOrder(new \DateTimeImmutable('2026-07-10 16:00'), [new RequestedLine($this->sticker, null, 2)]));
        $container->get(RefundOrderHandler::class)((string) $refunded->id());
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($event, [new CountedItem($this->pin, null, 8)]));

        $workspace = $this->placed->workspace();
        $this->imported = Order::imported('IMPORT-1', $workspace, null, null, [new OrderedItem($container->get(ProductRepository::class)->get(Ulid::fromString($mug))->sellable(null), 1)], new ImportedReceipt('etsy', '310', 'ETSY-310', new \DateTimeImmutable('2026-07-10 17:00'), Money::cents(700), Money::cents(100), PaymentMethod::Card, null, [], 'Remise Etsy', CostLabel::of('Frais')), []);
        $container->get(OrderRepository::class)->add($this->imported);
        $container->get(EntityManagerInterface::class)->flush();
    }

    public function testACleanWorkspaceBreaksNoPromise(): void
    {
        self::assertSame([], $this->audit());
    }

    public function testAnImportSurplusIsNotReported(): void
    {
        self::assertLessThan(0, $this->connection()->fetchOne('SELECT discount_total_cents FROM "order" WHERE reference = ?', ['IMPORT-1']));
        self::assertSame([], $this->audit());
    }

    public function testRowsHoldTheSixColumnsInOrder(): void
    {
        $this->connection()->executeStatement('UPDATE "order" SET total_cents = total_cents + 1 WHERE id = ?', [$this->placed->id()->toRfc4122()]);

        self::assertSame(['promise', 'workspace', 'reference', 'variant', 'recorded', 'expected'], array_keys($this->audit()[0]));
    }

    /**
     * @param list<string> $statements
     * @param list<string> $promises
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('brokenFigures')]
    public function testEachBrokenFigureGivesItsPromise(array $statements, array $promises, string $reference, string $variant, string $recorded, string $expected): void
    {
        foreach ($statements as $statement) {
            $this->connection()->executeStatement($this->fill($statement));
        }

        $rows = $this->audit();

        self::assertSame($promises, array_column($rows, 'promise'));
        self::assertSame([$this->fill($reference), $variant, $recorded, $expected], [$rows[0]['reference'], $rows[0]['variant'], $rows[0]['recorded'], $rows[0]['expected']]);
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, string, string, string, string}>
     */
    public static function brokenFigures(): iterable
    {
        $order = '{order}';
        $purchase = "SELECT l.id FROM stock_lot l JOIN stock_item i ON i.id = l.item_id WHERE i.product_id = '{sticker}' AND l.origin = 'purchase'";
        $shirtLot = "SELECT l.id FROM stock_lot l JOIN stock_item i ON i.id = l.item_id WHERE i.product_id = '{shirt}' AND i.variant = 'M'";
        yield 'a lot above its quantity' => [["UPDATE stock_lot SET remaining = quantity + 1 WHERE id = ($purchase)"], ['stock lot', 'stock lots'], '{sticker.reference}', '', '11/10', '0..10'];
        yield 'lots that do not add up' => [["UPDATE stock_lot SET remaining = remaining - 1 WHERE id = ($purchase)"], ['stock lots'], '{sticker.reference}', '', '6', '7'];
        yield 'units in and out that do not add up' => [
            ["UPDATE stock_item SET on_hand = on_hand + 1 WHERE product_id = '{shirt}' AND variant = 'M'", "UPDATE stock_lot SET remaining = remaining + 1 WHERE id = ($shirtLot)"],
            ['stock in-out'], '{shirt.reference}', 'M', '5', '4',
        ];
        yield 'a subtotal' => [["UPDATE \"order\" SET subtotal_cents = subtotal_cents + 1 WHERE id = '$order'"], ['order subtotal'], '{order.reference}', '', '3201', '3200'];
        yield 'a discount total' => [["UPDATE \"order\" SET discount_total_cents = discount_total_cents + 1 WHERE id = '$order'"], ['order discounts'], '{order.reference}', '', '201', '200'];
        yield 'a total' => [["UPDATE \"order\" SET total_cents = total_cents + 1 WHERE id = '$order'"], ['order total'], '{order.reference}', '', '3001', '3000'];
        yield 'a line share' => [["UPDATE order_line SET discount_cents = discount_cents + 1 WHERE id = (SELECT id FROM order_line WHERE order_id = '$order' ORDER BY id LIMIT 1)"], ['order line shares'], '{order.reference}', '', '201', '200'];
        yield 'a cost of goods' => [["UPDATE \"order\" SET cost_of_goods_cents = cost_of_goods_cents + 1 WHERE id = '$order'"], ['order cost of goods'], '{order.reference}', '', '351', '350'];
        yield 'a supplies cost' => [["UPDATE \"order\" SET supplies_cost_cents = supplies_cost_cents + 1 WHERE id = '$order'"], ['order supplies cost'], '{order.reference}', '', '11', '10'];
        yield 'channel costs' => [["UPDATE \"order\" SET channel_costs_cents = channel_costs_cents + 1 WHERE id = '$order'"], ['order channel costs'], '{order.reference}', '', '1', '0'];
    }

    public function testACountedItemIsSkippedByInOut(): void
    {
        $this->connection()->executeStatement("UPDATE stock_item SET on_hand = on_hand + 1 WHERE product_id = '{$this->uuid($this->pin)}'");
        $this->connection()->executeStatement("UPDATE stock_lot SET remaining = remaining + 1 WHERE item_id = (SELECT id FROM stock_item WHERE product_id = '{$this->uuid($this->pin)}')");

        self::assertSame([], $this->audit());
    }

    public function testVariantsAreMatchedWithoutCaseNorSpaces(): void
    {
        $this->connection()->executeStatement("UPDATE order_line SET variant = ' m ' WHERE order_id = '{$this->placed->id()->toRfc4122()}' AND variant = 'M'");

        self::assertSame([], $this->audit());
    }

    private function fill(string $text): string
    {
        return strtr($text, [
            '{order.reference}' => $this->placed->reference(),
            '{sticker.reference}' => $this->referenceOf($this->sticker),
            '{shirt.reference}' => $this->referenceOf($this->shirt),
            '{order}' => $this->placed->id()->toRfc4122(),
            '{sticker}' => $this->uuid($this->sticker),
            '{shirt}' => $this->uuid($this->shirt),
        ]);
    }

    private function referenceOf(string $productId): string
    {
        $reference = $this->connection()->fetchOne('SELECT reference FROM product WHERE id = ?', [$this->uuid($productId)]);

        return \is_string($reference) ? $reference : throw new \LogicException('No product reference');
    }

    private function uuid(string $id): string
    {
        return Ulid::fromString($id)->toRfc4122();
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    /**
     * @return list<array<string, string>>
     */
    private function audit(): array
    {
        $sql = file_get_contents(\dirname(__DIR__, 3).'/deploy/audit-figures.sql');
        self::assertIsString($sql);
        $rows = [];
        foreach ($this->connection()->fetchAllAssociative($sql) as $row) {
            $row = array_map(static fn (mixed $value): string => \is_string($value) ? $value : throw new \LogicException('The audit returns text only'), $row);
            if (self::WORKSPACE === $row['workspace']) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
