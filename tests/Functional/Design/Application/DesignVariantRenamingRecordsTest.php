<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\RenameDesignVariant\RenameDesignVariantHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\LinkExternalItem\LinkExternalItemHandler;
use App\Integration\Domain\ExternalItem;
use App\Integration\Domain\ExternalItemRepository;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\ProductRepository;
use App\Product\Infrastructure\Persistence\Doctrine\DoctrineVariantRelabelling;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Shared\Application\Transaction;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Stock\Domain\StockCheckLine;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\SellsTheFormatAlone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class DesignVariantRenamingRecordsTest extends KernelTestCase
{
    use ActsAsUser;
    use SellsTheFormatAlone;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testRenamingAVariantRewritesOnlyTheCombinationInEveryStoredRecord(): void
    {
        $design = $this->sellingTheFormatAloneToo();
        $product = $this->product('Carte Renard')->id;
        $this->recordEverywhere($product, ['15x15 · 8x8', '8x8']);
        $before = $this->storedLabels($product);

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, '8x8', 'Bleu');
        $this->clear();

        self::assertSame(array_fill_keys(array_keys($before), ['15x15 · 8x8', '8x8']), $before);
        self::assertSame(array_fill_keys(array_keys($before), ['15x15 · Bleu', '8x8']), $this->storedLabels($product));
    }

    /**
     * @param list<string> $variants
     */
    private function recordEverywhere(string $productId, array $variants): void
    {
        $container = self::getContainer();
        $lines = array_map(static fn (string $variant): RequestedLine => new RequestedLine($productId, $variant, 1), $variants);
        foreach ($variants as $variant) {
            $container->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice($variant, 100, DiscountRules::product($productId, 1, $variant)));
        }
        $event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $orderId = $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), $lines))->id();
        $supplier = (string) $container->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie'))->id();
        $container->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplier, new \DateTimeImmutable('2030-03-01'), array_map(static fn (string $variant): PurchaseLine => new PurchaseLine($productId, $variant, 1, 100), $variants)));
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($event, array_map(static fn (string $variant): CountedItem => new CountedItem($productId, $variant, 1), $variants)));

        $sold = $container->get(ProductRepository::class)->get(Ulid::fromString($productId));
        $item = ExternalItem::seen($sold->workspace(), 'sumup', 'renard', 'renard', 'Carte Renard', null, new \DateTimeImmutable());
        $container->get(ExternalItemRepository::class)->add($item);
        $order = $container->get(OrderRepository::class)->get($orderId);
        foreach ($variants as $variant) {
            $order->supplySet()->add($sold->sellable($variant), 1, Money::zero());
        }
        $container->get(Transaction::class)->saveChanges();
        $container->get(LinkExternalItemHandler::class)('sumup', (string) $item->id(), $lines);
        foreach ($container->get(EntityManagerInterface::class)->getRepository(StockCheckLine::class)->findAll() as $line) {
            $line->moveTo(new ItemKey($sold->id(), $line->variant()), $sold->sellable($line->variant()), false, new Ulid());
        }
        $container->get(Transaction::class)->saveChanges();
        $this->clear();
    }

    /**
     * @return array<string, list<string>>
     */
    private function storedLabels(string $productId): array
    {
        $queries = [
            'order_line.takings' => "SELECT e #>> '{item,variant}' FROM order_line, jsonb_array_elements(takings) AS e",
            'order_supply.takings' => "SELECT e #>> '{item,variant}' FROM order_supply, jsonb_array_elements(takings) AS e",
            'stock_check_line.moves' => "SELECT e ->> 'variant' FROM stock_check_line, jsonb_array_elements(moves) AS e",
            'order.applied_discounts' => "SELECT c ->> 'variant' FROM \"order\", jsonb_array_elements(applied_discounts) AS d, jsonb_array_elements(d -> 'covers') AS c",
        ];
        foreach (DoctrineVariantRelabelling::TABLES as $table) {
            $queries[$table] = \sprintf("SELECT variant FROM %s WHERE product_id = '%s'", $table, Ulid::fromString($productId)->toRfc4122());
        }
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();

        return array_map(static function (string $query) use ($connection): array {
            $labels = array_values(array_unique(array_filter($connection->fetchFirstColumn($query), is_string(...))));
            sort($labels);

            return $labels;
        }, $queries);
    }
}
