<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Application\ExternalSale;
use App\Integration\Domain\ExternalItem;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\DeleteProduct\DeleteProductHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Shared\Domain\Money;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\ImportsSumUpSales;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportSumUpItemsTest extends KernelTestCase
{
    use ImportsSumUpSales;

    public function testARenamedProductKeepsReceivingItsSumUpSales(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $sticker = (string) self::getContainer()->get(CreateProductTypeHandler::class)('Sticker', variants: ['mat'])->id();
        $product = self::createProduct('Black kitties Vase Sticker', 300, 0, ['mat'], $sticker);
        $this->sellZines('Black kitties Vase Sticker', 'TX-1');
        $this->import();

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($product, 'Chat noir au vase', 300, ['mat'], $sticker));
        $this->sellZines('Black kitties Vase Sticker', 'TX-1', 'TX-2');
        $report = $this->import();

        self::assertSame([1, 0], [$report->ordersImported, $report->productsCreated]);
        self::assertSame(['Sticker Chat noir au vase'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'displayName'));
    }

    public function testMovingAnImportedProductTakesItsSumUpItemAlong(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $fanzine = self::createProduct('Fanzine', 1_000);
        $this->sellZines('Zine', 'TX-1');
        $this->import();

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->productNamed('Zine'), null, $fanzine, null, null));
        $this->sellZines('Zine', 'TX-1', 'TX-2');
        $report = $this->import();

        self::assertSame([1, 0], [$report->ordersImported, $report->productsCreated]);
        self::assertSame(['Fanzine'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'name'));
    }

    public function testAnItemLinkedToADeletedProductIsResolvedAgain(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $this->sellZines('Zine', 'TX-1');
        $this->import();

        self::getContainer()->get(DeleteProductHandler::class)($this->productNamed('Zine'));
        self::getContainer()->get('doctrine')->getManager()->clear();
        $this->sellZines('Zine', 'TX-1', 'TX-2');
        $report = $this->import();

        self::assertSame([1, 1, 0, 1], [$report->ordersImported, $report->productsCreated, $report->itemsToLink, $report->linksDropped]);
    }

    public function testAnItemSeenAgainIsFoundThroughItsHashedKey(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $this->sellZines('Zine', 'TX-1');
        $this->import();
        $connection = self::getContainer()->get(Connection::class);
        $keys = $connection->fetchFirstColumn('SELECT item_key FROM external_item');
        $ref = $connection->fetchOne('SELECT external_ref FROM external_item');
        $variation = $connection->fetchOne('SELECT variation FROM external_item');
        self::assertIsString($ref);
        self::assertSame([ExternalItem::keyOf($ref, \is_string($variation) ? $variation : null)], $keys);

        self::getContainer()->get('doctrine')->getManager()->clear();
        $this->sellZines('Zine', 'TX-1', 'TX-2');
        $report = $this->import();

        self::assertSame([1, 0], [$report->ordersImported, $report->productsCreated]);
        self::assertSame($keys, $connection->fetchFirstColumn('SELECT item_key FROM external_item'));
    }

    private function sellZines(string $name, string ...$codes): void
    {
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn(array_values(array_map(
            static fn (string $code): ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_000), [ExternalSales::line($name, Money::cents(1_000), 1)]),
            $codes,
        )));
    }

    private function productNamed(string $name): string
    {
        foreach (self::getContainer()->get(ListProductsHandler::class)() as $product) {
            if ($product->name === $name) {
                return $product->id;
            }
        }
        self::fail("no product named $name");
    }
}
