<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared;

use App\Integration\Domain\ExternalItemComponent;
use App\Order\Domain\OrderSupply;
use App\Purchasing\Domain\SupplierOrderLine;
use App\Stock\Domain\StockCheckLine;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ItemKeyMappingTest extends KernelTestCase
{
    /**
     * @param class-string $entity
     */
    #[DataProvider('entities')]
    public function testItemKeyKeepsTheLooseColumnNames(string $entity): void
    {
        $metadata = self::getContainer()->get(EntityManagerInterface::class)->getClassMetadata($entity);

        self::assertSame(
            ['product_id', 'variant'],
            [$metadata->getColumnName('itemKey.productId'), $metadata->getColumnName('itemKey.variant')],
        );
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function entities(): iterable
    {
        yield 'order supply' => [OrderSupply::class];
        yield 'supplier order line' => [SupplierOrderLine::class];
        yield 'stock check line' => [StockCheckLine::class];
        yield 'external item component' => [ExternalItemComponent::class];
    }
}
