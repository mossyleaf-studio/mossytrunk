<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Product\Domain\ProductRepository;
use App\Stock\Application\LowStockThresholds;
use App\Stock\Application\VariantStock;
use App\Stock\Domain\Exception\NegativeLowStockThreshold;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class LowStockThresholdsTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testAProductKeepsTheThresholdItWasCreatedWith(): void
    {
        $custom = Ulid::fromString(self::createProduct('Sticker', 400, lowStockThreshold: 3));
        $default = Ulid::fromString(self::createProduct('Print', 400));

        $thresholds = self::getContainer()->get(LowStockThresholds::class);

        self::assertSame([3, 10], [$thresholds->of($custom), $thresholds->of($default)]);
        self::assertSame([(string) $custom => 3, (string) $default => 10], $thresholds->byProduct());
    }

    public function testAProductWithoutASettingReadsTheDefault(): void
    {
        $id = Ulid::fromString(self::createProduct('Sticker', 400, lowStockThreshold: 3));
        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM product_stock_setting WHERE product_id = ?', [$id->toRfc4122()]);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $thresholds = self::getContainer()->get(LowStockThresholds::class);

        self::assertSame(10, $thresholds->of($id));
        self::assertSame([], $thresholds->byProduct());
    }

    public function testAlertingBelowCreatesTheMissingSettingsAndChangesTheOthers(): void
    {
        $known = Ulid::fromString(self::createProduct('Sticker', 400, lowStockThreshold: 3));
        $missing = Ulid::fromString(self::createProduct('Print', 400));
        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM product_stock_setting WHERE product_id = ?', [$missing->toRfc4122()]);
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $products = self::getContainer()->get(ProductRepository::class)->getMany([$known, $missing]);

        self::getContainer()->get(VariantStock::class)->alertBelow($products, 6);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $thresholds = self::getContainer()->get(LowStockThresholds::class);
        self::assertSame([6, 6], [$thresholds->of($known), $thresholds->of($missing)]);
        self::assertCount(2, $thresholds->byProduct());
    }

    public function testANegativeThresholdIsRefused(): void
    {
        $product = self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString(self::createProduct('Sticker', 400)));

        $this->expectException(NegativeLowStockThreshold::class);
        self::getContainer()->get(VariantStock::class)->alertBelow([$product], -1);
    }
}
