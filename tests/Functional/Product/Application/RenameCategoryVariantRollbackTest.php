<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Product\Domain\ProductKind;
use App\Product\Infrastructure\Persistence\Doctrine\DoctrineVariantRelabelling;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\SalesChannelRepository;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class RenameCategoryVariantRollbackTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $print;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $this->print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print', variants: ['A4', 'A3'])->id();
    }

    public function testAFlushFailingAfterTheRelabelLeavesTheOldLabelEverywhereOnceTheRequestRollsBack(): void
    {
        $container = self::getContainer();
        $forest = self::createProduct('Forêt', 1_500, 300, ['A4', 'A3'], $this->print);
        $sleeve = (string) $container->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, ['A4', 'A3'], $this->print, kind: ProductKind::Supply));
        $container->get(RestockHandler::class)(new Restock($forest, 'A4', 5, 1_500));
        $container->get(RestockHandler::class)(new Restock($sleeve, 'A4', 10, 50));
        $container->get(OfferSuppliesHandler::class)((string) $container->get(SalesChannelRepository::class)->main()->id(), [$sleeve]);
        $order = (string) $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($forest, 'A4', 1)]))->id();
        $container->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([$order], [new RequestedLine($sleeve, 'A4', 2)]));
        $supplier = (string) $container->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $container->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplier, new \DateTimeImmutable('2030-03-01'), [new PurchaseLine($forest, 'A4', 10, 2_000)]));
        $this->seedWhatNoHandlerHereWrites($order, $forest);
        $before = $this->labels();
        self::assertSame(DoctrineVariantRelabelling::TABLES, array_keys(array_diff_key($before, ['order.applied_discounts' => 0])));
        foreach ($before as $table => $variants) {
            self::assertContains('A4', $variants, $table);
        }

        $container->get(EntityManagerInterface::class)->getEventManager()->addEventListener(Events::onFlush, new class {
            public function onFlush(): never
            {
                throw new \RuntimeException('The flush failed.');
            }
        });

        $connection = $container->get(Connection::class);
        $connection->beginTransaction();
        try {
            $container->get(RenameCategoryVariantHandler::class)($this->print, 'A4', 'Grand');
            self::fail('The flush should have failed.');
        } catch (\RuntimeException $failure) {
            self::assertSame('The flush failed.', $failure->getMessage());
        }
        $connection->rollBack();

        self::assertSame($before, $this->labels());
    }

    private function seedWhatNoHandlerHereWrites(string $order, string $product): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $workspace = $connection->fetchOne('SELECT workspace_id FROM stock_item LIMIT 1');
        $event = $connection->fetchOne('SELECT id FROM event LIMIT 1');
        $product = Ulid::fromString($product)->toRfc4122();
        $check = (new Ulid())->toRfc4122();
        $item = (new Ulid())->toRfc4122();
        $connection->executeStatement('INSERT INTO stock_check (id, checked_at, workspace_id, event_id) VALUES (?, now(), ?, ?)', [$check, $workspace, $event]);
        $connection->executeStatement("INSERT INTO stock_check_line (id, product_id, variant, product_name, expected, counted, unexplained, dismissed_units, loss_cost_cents, moves, check_id) VALUES (?, ?, 'A4', 'Forêt', 5, 5, 0, 0, 0, '[]', ?)", [(new Ulid())->toRfc4122(), $product, $check]);
        $connection->executeStatement("INSERT INTO external_item (id, service, item_key, external_ref, label, seen_at, workspace_id, outside_catalogue) VALUES (?, 'etsy', 'k', 'r', 'Forêt', now(), ?, false)", [$item, $workspace]);
        $connection->executeStatement("INSERT INTO external_item_component (id, product_id, variant, quantity, external_item_id) VALUES (?, ?, 'A4', 1, ?)", [(new Ulid())->toRfc4122(), $product, $item]);
        $connection->executeStatement(
            'UPDATE "order" SET applied_discounts = ? WHERE id = ?',
            [json_encode([['label' => 'Remise', 'amount' => 100, 'covers' => [['productId' => (string) Ulid::fromString($product), 'variant' => 'A4', 'quantity' => 1]]]], JSON_THROW_ON_ERROR), Ulid::fromString($order)->toRfc4122()],
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private function labels(): array
    {
        $connection = self::getContainer()->get(Connection::class);
        $labels = [];
        foreach (DoctrineVariantRelabelling::TABLES as $table) {
            $labels[$table] = array_map(static fn (mixed $variant): string => \is_string($variant) ? $variant : '', $connection->fetchFirstColumn(\sprintf('SELECT variant FROM %s ORDER BY variant', $table)));
        }
        $labels['order.applied_discounts'] = array_map(static fn (mixed $variant): string => \is_string($variant) ? $variant : '', $connection->fetchFirstColumn("SELECT c ->> 'variant' FROM \"order\", jsonb_array_elements(applied_discounts) AS d, jsonb_array_elements(d -> 'covers') AS c"));

        return $labels;
    }
}
