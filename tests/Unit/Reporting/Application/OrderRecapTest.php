<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reporting\Application;

use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Reporting\Application\GetEventReport\OrderRecap;
use App\Reporting\Domain\ProductSales;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderRecapTest extends TestCase
{
    public function testGroupsByCategoryThenProductThenVariant(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $sticker = Category::create(TestWorkspace::get(), 'Sticker', 'STI');
        $foret = Product::create(TestWorkspace::get(), 'PRI-FORET', 'Forêt', Money::cents(1_500), variants: ['A4', 'A3'], category: $print, now: TestMoment::get());
        $riviere = Product::create(TestWorkspace::get(), 'PRI-RIVIERE', 'Rivière', Money::cents(1_500), variants: ['A4'], category: $print, now: TestMoment::get());
        $mousse = Product::create(TestWorkspace::get(), 'STI-MOUSSE', 'Mousse', Money::cents(400), category: $sticker, now: TestMoment::get());
        $deletedId = new Ulid();

        $groups = OrderRecap::group([
            self::sales($foret, 'A4', 3, 4_500),
            self::sales($foret, 'A3', 1, 1_500),
            self::sales($riviere, 'A4', 2, 3_000),
            self::sales($mousse, null, 5, 2_000, cost: 0),
            new ProductSales('Ancien produit', $deletedId, 'Ancien produit', null, 1, Money::cents(900), Money::cents(900), Money::cents(100), false, 0, Money::zero()),
        ], [
            (string) $foret->id() => $foret,
            (string) $riviere->id() => $riviere,
            (string) $mousse->id() => $mousse,
        ]);

        self::assertSame(['Print', 'Sticker', null], array_column($groups, 'category'));
        self::assertSame(6, $groups[0]['quantity']);
        self::assertSame(9_000, $groups[0]['sales']);
        self::assertSame(['Print Forêt', 'Print Rivière'], array_column($groups[0]['products'], 'name'));
        self::assertSame(['A4', 'A3'], array_column($groups[0]['products'][0]['variants'], 'variant'));
        self::assertSame(4, $groups[0]['products'][0]['quantity']);
        self::assertSame([], $groups[1]['products'][0]['variants'], 'unique product: no variant level');
        self::assertTrue($groups[1]['unknownCost']);
        self::assertSame('Ancien produit', $groups[2]['products'][0]['name']);
    }

    public function testLinesWithoutProductKeepOneRowPerName(): void
    {
        $groups = OrderRecap::group([
            new ProductSales('Produit inconnu', null, 'Produit inconnu', null, 1, Money::cents(300), Money::cents(300), Money::zero(), false, 0, Money::zero()),
            new ProductSales('Tasse', null, 'Tasse', null, 2, Money::cents(1_000), Money::cents(1_000), Money::zero(), false, 0, Money::zero()),
            new ProductSales('Mug', null, 'Mug', null, 1, Money::cents(400), Money::cents(400), Money::zero(), false, 0, Money::zero()),
        ], []);

        self::assertSame([null], array_column($groups, 'category'));
        self::assertEqualsCanonicalizing(['Produit inconnu', 'Tasse', 'Mug'], array_column($groups[0]['products'], 'name'));
        self::assertSame(1_700, $groups[0]['sales']);
    }

    public function testMarkedLineNamedLikeAnUnidentifiedOneKeepsItsOwnRow(): void
    {
        $groups = OrderRecap::group([
            new ProductSales('Produit inconnu', null, 'Produit inconnu', null, 1, Money::cents(500), Money::cents(500), Money::zero(), true, 0, Money::zero()),
            new ProductSales('Produit inconnu', null, 'Produit inconnu', null, 1, Money::cents(1_000), Money::cents(1_000), Money::zero(), false, 0, Money::zero(), true),
        ], []);

        $products = $groups[0]['products'];
        self::assertCount(2, $products);
        self::assertSame([1_000, 500], array_column($products, 'sales'));
        self::assertSame([true, false], array_column($products, 'outsideCatalogue'));
        self::assertSame([false, true], array_column($products, 'unknownCost'));
        self::assertSame(1_500, $groups[0]['sales']);
    }

    private static function sales(Product $product, ?string $variant, int $quantity, int $sales, int $cost = 100): ProductSales
    {
        return new ProductSales($product->displayName(), $product->id(), $product->displayName(), $variant, $quantity, Money::cents($sales), Money::cents($sales), Money::cents($cost * $quantity), 0 === $cost, 0, Money::zero());
    }
}
