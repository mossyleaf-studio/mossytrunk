<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Application\ExportCatalogue\ExportCatalogueHandler;
use App\Product\Application\ArchiveProduct\ArchiveProductHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class ExportCatalogueTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testExportsTheActiveCatalogueWithTheNamesTheSalesImportRecognises(): void
    {
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print', variants: ['A4', 'A5', 'A3'])->id();
        $forest = self::createProduct('Forêt', 1_500, variants: ['A4', 'A5', 'A3'], categoryId: $print);
        self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($forest))->category()->archiveVariants(['A3']);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $archived = self::createProduct('Ancien', 900, categoryId: (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker')->id());
        self::getContainer()->get(ArchiveProductHandler::class)($archived);

        self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Carton', 0, categoryId: (string) self::getContainer()->get(CreateCategoryHandler::class)('Emballage')->id(), kind: ProductKind::Supply));

        $file = self::getContainer()->get(ExportCatalogueHandler::class)('sumup');

        self::assertSame(1, $file->itemCount);
        self::assertMatchesRegularExpression('/^catalogue-sumup-\d{4}-\d{2}-\d{2}\.csv$/', $file->filename);
        self::assertStringContainsString("Print Forêt,,,,,,,,Print\r\n,A4,15.00,", $file->content);
        self::assertStringContainsString(',A5,15.00,', $file->content);
        self::assertStringNotContainsString('A3', $file->content);
        self::assertStringNotContainsString('Ancien', $file->content);
        self::assertStringNotContainsString('Carton', $file->content);
    }
}
