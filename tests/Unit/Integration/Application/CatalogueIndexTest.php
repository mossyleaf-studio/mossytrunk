<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Application;

use App\Integration\Application\CatalogueIndex;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\Money;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class CatalogueIndexTest extends TestCase
{
    public function testAProductRegisteredAfterAFailedSearchIsFoundByItsReference(): void
    {
        $index = new CatalogueIndex(self::createStub(ProductRepository::class));
        self::assertNull($index->withReference('NEW-1'));
        $product = Product::create(TestWorkspace::get(), 'NEW-1', 'Bougie', Money::cents(800), TestCategory::get(), TestMoment::get(), ['A4']);

        $index->register($product);

        self::assertSame($product, $index->withReference(' NEW-1 '));
        self::assertNull($index->withReference('new-1'));
        self::assertSame([$product, 'A4'], $index->withVariantSku('NEW-1-A4'));
    }

    public function testASkuIsMatchedUpToTheLongestOneAProductCanHave(): void
    {
        $index = new CatalogueIndex(self::createStub(ProductRepository::class));
        $reference = 'é-'.str_repeat('é', 62);
        $variant = 'à-'.str_repeat('à', 253);
        $product = Product::create(TestWorkspace::get(), $reference, 'Bougie', Money::cents(800), TestCategory::get(), TestMoment::get(), [$variant]);
        $index->register($product);

        self::assertSame([$product, $variant], $index->withVariantSku(' '.$reference.'-'.$variant.' '));
        self::assertNull($index->withVariantSku($reference.'- '.$variant));
    }
}
