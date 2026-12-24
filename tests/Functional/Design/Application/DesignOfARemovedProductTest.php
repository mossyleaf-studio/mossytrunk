<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\AddDesignVariant\AddDesignVariantHandler;
use App\Design\Application\ArchiveDesignVariant\ArchiveDesignVariantHandler;
use App\Design\Application\RemoveDesignVariant\RemoveDesignVariantHandler;
use App\Design\Application\RenameDesignVariant\RenameDesignVariantHandler;
use App\Product\Application\DeleteProduct\DeleteProductHandler;
use App\Product\Application\DeleteProducts\DeleteProducts;
use App\Product\Application\DeleteProducts\DeleteProductsHandler;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesCategories;
use App\Tests\Support\CreatesDesignedProducts;
use App\Tests\Support\CreatesProducts;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DesignOfARemovedProductTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesCategories;
    use CreatesDesignedProducts;
    use CreatesProducts;

    private string $category;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->category = self::createCategory('Carte', ['15x15' => 500]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function removals(): iterable
    {
        yield 'every variant moved away' => ['move'];
        yield 'product without variants moved whole' => ['moveWhole'];
        yield 'deleted' => ['delete'];
        yield 'deleted in a group' => ['deleteMany'];
    }

    #[DataProvider('removals')]
    public function testADesignLosesTheCardOfARemovedProductAndStaysUsable(string $removal): void
    {
        if ('moveWhole' === $removal) {
            $this->category = self::createCategory('Pin', ['' => 500]);
        }
        $design = $this->validated('Renard', $this->category, 'moveWhole' === $removal ? [] : ['Vert']);
        $product = $this->product('moveWhole' === $removal ? 'Pin Renard' : 'Carte Renard');
        $target = self::createProduct('Loup', 500, variants: 'moveWhole' === $removal ? [] : $product->variants, categoryId: $this->category);

        match ($removal) {
            'move' => array_map(fn (string $variant) => self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($product->id, $variant, $target, null, $variant)), $product->variants),
            'moveWhole' => self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($product->id, null, $target, null, null)),
            'delete' => self::getContainer()->get(DeleteProductHandler::class)($product->id),
            default => self::getContainer()->get(DeleteProductsHandler::class)(new DeleteProducts([$product->id])),
        };
        $this->clear();

        self::assertSame(['validated', []], [$this->view($design)->status, $this->view($design)->renditions]);
        self::getContainer()->get(AddDesignVariantHandler::class)($design, 'Rouge');
        self::getContainer()->get(RenameDesignVariantHandler::class)($design, 'Rouge', 'Bleu');
        self::getContainer()->get(ArchiveDesignVariantHandler::class)($design, 'Bleu', true);
        self::getContainer()->get(ArchiveDesignVariantHandler::class)($design, 'Bleu', false);
        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, 'Bleu');
        $this->clear();
        self::assertSame('moveWhole' === $removal ? [] : ['Vert'], $this->view($design)->variants);
    }

    public function testADesignKeepsItsCardWhileTheProductHasVariantsLeft(): void
    {
        $design = $this->validated('Renard', $this->category, ['Vert', 'Bleu']);
        $product = $this->product('Carte Renard');
        $target = self::createProduct('Loup', 500, variants: $product->variants, categoryId: $this->category);

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($product->id, $product->variants[0], $target, null, $product->variants[0]));
        $this->clear();

        self::assertSame([$product->id], array_column($this->view($design)->renditions, 'productId'));
    }
}
