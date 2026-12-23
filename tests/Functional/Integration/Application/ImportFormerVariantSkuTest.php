<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Product\Domain\Product;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class ImportFormerVariantSkuTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testAnOldVariantSkuStillReachesTheProductWhoseLabelBecameItsFormat(): void
    {
        self::createProduct('Mousse', 400, reference: 'WEB-STICKER');
        $print = self::createProduct('Forêt', 1_800, reference: 'WEB-PRINT');
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET former_variant = \'a4\' WHERE reference = \'WEB-PRINT\'');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'website', ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']);

        $report = self::getContainer()->get(ImportSalesHandler::class)('website');

        self::assertSame([0, 0], [$report->productsCreated, $report->itemsToLink]);
        self::assertSame(1, self::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM order_line WHERE product_id = ? AND variant IS NULL', [Ulid::fromString($print)->toRfc4122()]));
    }

    public function testTheFormerVariantSurvivesAChangeOfVariants(): void
    {
        $print = self::createProduct('Forêt', 1_800);
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET former_variant = \'a4\'');
        $entities = self::getContainer()->get(EntityManagerInterface::class);
        $entities->clear();
        $product = $entities->find(Product::class, Ulid::fromString($print));
        self::assertNotNull($product);

        $product->addVariant('holo');
        $product->renameVariant('holo', 'mat');
        $product->archiveVariant('mat', true);
        $product->replaceVariants(['mat']);
        $product->removeVariant('mat');
        $entities->flush();
        $entities->clear();

        self::assertTrue($entities->find(Product::class, Ulid::fromString($print))?->wasSoldAs('A4'));
    }

    public function testALineNamingTheFormerVariantAfterTheProductStillReachesIt(): void
    {
        $print = self::createProduct('Forêt', 1_800);
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE product SET former_variant = \'a4\'');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('TX-1', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_800), [ExternalSales::line('Forêt A4', Money::cents(1_800), 1)]),
        ]);

        $report = self::getContainer()->get(ImportSalesHandler::class)('sumup');

        self::assertSame([0, 0], [$report->productsCreated, $report->itemsToLink]);
        self::assertSame(1, self::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM order_line WHERE product_id = ?', [Ulid::fromString($print)->toRfc4122()]));
    }
}
