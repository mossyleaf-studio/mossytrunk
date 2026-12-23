<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\ArchiveDesignVariant\ArchiveDesignVariantHandler;
use App\Design\Application\RemoveDesignVariant\RemoveDesignVariantHandler;
use App\Design\Application\RenameDesignVariant\RenameDesignVariantHandler;
use App\Product\Application\UpdateCategory\UpdateCategoryHandler;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesCategories;
use App\Tests\Support\CreatesDesignedProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DesignVariantSpelledLikeAFormatTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesCategories;
    use CreatesDesignedProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testAVariantSpelledLikeALaterFormatIsArchivedAndRenamedAloneOnTheProducts(): void
    {
        $design = $this->soldWithAVariantSpelledLikeALaterFormat();

        self::getContainer()->get(ArchiveDesignVariantHandler::class)($design, '8x8', true);
        $this->clear();
        self::assertSame(['15x15 · Vert', '8x8 · Vert'], $this->product('Carte Renard')->activeVariants);

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, '8x8', 'Bleu');
        $this->clear();

        $renard = $this->product('Carte Renard');
        self::assertSame(['15x15 · Vert', '15x15 · Bleu', '8x8 · Vert'], $renard->variants);
        self::assertSame(['8x8 · Vert' => 7], array_filter(array_column($renard->stock, 'onHand', 'variant')));
    }

    public function testRemovingAVariantSpelledLikeALaterFormatKeepsTheFormatAndItsStock(): void
    {
        $design = $this->soldWithAVariantSpelledLikeALaterFormat();

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, '8x8');
        $this->clear();

        $renard = $this->product('Carte Renard');
        self::assertSame(['15x15 · Vert', '8x8 · Vert'], $renard->variants);
        self::assertSame(7, $renard->onHand);
    }

    public function testRenamingAFormatLeavesTheVariantSpelledLikeIt(): void
    {
        $category = self::createCategory('Mug', ['petit' => 500]);
        $design = $this->validated('Renard', $category, ['mat', 'brillant']);
        $product = $this->product('Mug Renard')->id;
        self::getContainer()->get(RestockHandler::class)(new Restock($product, 'petit · mat', 2, 100));
        self::getContainer()->get(UpdateCategoryHandler::class)($category, 'Mug', '#5b7f3a', null, ['petit', 'mat']);

        self::getContainer()->get(RenameCategoryVariantHandler::class)($category, 'mat', 'matte');
        $this->clear();

        $mug = $this->product('Mug Renard');
        self::assertSame(['petit · mat', 'petit · brillant'], $mug->variants);
        self::assertSame(['petit · mat' => 2], array_filter(array_column($mug->stock, 'onHand', 'variant')));
        self::assertSame(['mat', 'brillant'], $this->view($design)->variants);
    }

    private function soldWithAVariantSpelledLikeALaterFormat(): string
    {
        $category = self::createCategory('Carte', ['15x15' => 500]);
        $design = $this->validated('Renard', $category, ['Vert', '8x8']);
        self::getContainer()->get(UpdateCategoryHandler::class)($category, 'Carte', '#5b7f3a', null, ['15x15', '8x8']);
        $product = $this->product('Carte Renard')->id;
        $this->sellAs($product, 'Carte Renard', $category, ['15x15 · Vert', '15x15 · 8x8', '8x8 · Vert']);
        self::getContainer()->get(RestockHandler::class)(new Restock($product, '8x8 · Vert', 7, 100));

        return $design;
    }
}
