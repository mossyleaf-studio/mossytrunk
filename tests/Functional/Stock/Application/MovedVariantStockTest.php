<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Tests\Support\SellsFromStock;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MovedVariantStockTest extends KernelTestCase
{
    use SellsFromStock;

    public function testMovingAVariantMovesItsStock(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 4, 3_600);
        $this->restock($hoodie, 'M', 1, 1_500);

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        self::assertSame([['variant' => 'M', 'onHand' => 5, 'low' => true, 'negative' => false]], $this->product($hoodie)->stock);
        self::assertSame(0, $this->product($this->tshirt)->onHand);
    }

    public function testRemovingAVariantForgetsItsStock(): void
    {
        $this->restock($this->tshirt, 'S', 4, 3_600);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($this->tshirt, 'T-shirt', 2_000, ['M']));
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($this->tshirt, 'T-shirt', 2_000, ['S', 'M']));
        $this->clear();

        self::assertSame(0, $this->product($this->tshirt)->onHand);
    }

    public function testAUniqueProductGivenVariantsKeepsItsStockOnTheFirstOne(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->clear();

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($this->sticker, 'Sticker', 400, ['M', 'S'], lowStockThreshold: 5));
        $this->clear();

        self::assertSame([
            ['variant' => 'M', 'onHand' => 10, 'low' => false, 'negative' => false],
            ['variant' => 'S', 'onHand' => 0, 'low' => true, 'negative' => false],
        ], $this->product($this->sticker)->stock);
        self::assertSame(100, $this->product($this->sticker)->stockUnitCost);
    }

    public function testAProductLosingItsLastVariantKeepsItsStockOnTheFormats(): void
    {
        $poster = (string) self::getContainer()->get(CreateCategoryHandler::class)('Poster', variants: ['15x15', '8x8'])->id();
        $print = (string) self::createProduct('Affiche', 1_500, 500, ['15x15 · vert', '15x15 · rouge', '8x8 · vert'], $poster);
        $this->restock($print, '15x15 · vert', 4, 400);
        $this->restock($print, '15x15 · rouge', 3, 300);
        $this->restock($print, '8x8 · vert', 2, 200);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($print, 'Affiche', 1_500, ['15x15', '8x8'], $poster));
        $this->clear();

        self::assertSame(['15x15' => 7, '8x8' => 2], array_column($this->product($print)->stock, 'onHand', 'variant'));
    }

    public function testAProductLosingAllItsVariantsKeepsTheirStock(): void
    {
        $tote = (string) self::getContainer()->get(CreateCategoryHandler::class)('Tote')->id();
        $this->restock($this->tshirt, 'S', 4, 3_600);
        $this->restock($this->tshirt, 'M', 2, 1_800);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($this->tshirt, 'T-shirt', 2_000, [], $tote));
        $this->clear();

        self::assertSame([['variant' => null, 'onHand' => 6, 'low' => true, 'negative' => false]], $this->product($this->tshirt)->stock);
    }
}
