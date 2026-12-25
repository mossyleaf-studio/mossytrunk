<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\AdjustRendition\AdjustRendition;
use App\Design\Application\AdjustRendition\AdjustRenditionHandler;
use App\Design\Application\AttachProductToDesign\AttachProductToDesignHandler;
use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\DeclineDesign\DeclineDesignHandler;
use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Design\Application\DesignView;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\ListDesigns\ListDesignsHandler;
use App\Design\Application\ValidateCollection\ValidateCollectionHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Design\Application\WithdrawRendition\WithdrawRenditionHandler;
use App\Design\Application\WorkOnCollection\WorkOnCollectionHandler;
use App\Design\Application\WorkOnDesign\WorkOnDesignHandler;
use App\Design\Domain\DesignCollectionRepository;
use App\Design\Domain\Exception\ProductAlreadyDesigned;
use App\Identity\Domain\User;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\DeleteCategory\DeleteCategoryHandler;
use App\Product\Application\GetProduct\GetProductHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\Exception\CategoryStillUsed;
use App\Product\Domain\Exception\VariantChoiceMissing;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesCategories;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DomainExceptions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Ulid;

final class DesignUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use ClockSensitiveTrait;
    use CreatesCategories;
    use CreatesProducts;

    private User $member;
    private string $print;
    private string $sticker;

    protected function setUp(): void
    {
        $this->member = self::actAsMemberOf();
        $this->print = self::createCategory('Print', ['15x15' => 500, '8x8' => 300]);
        $this->sticker = self::createCategory('Sticker', ['' => 400]);
    }

    public function testAGreenAndRedDesignBecomesOneProductWithFourCombinationsAtTheFormatPrices(): void
    {
        $designId = $this->design('Forêt', [$this->print], ['Vert', 'Rouge']);

        self::assertSame(1, self::getContainer()->get(ValidateDesignHandler::class)($designId));
        $this->clear();

        $product = $this->product('Print Forêt');
        self::assertSame(['15x15 · Vert', '15x15 · Rouge', '8x8 · Vert', '8x8 · Rouge'], $product->variants);
        self::assertSame([['15x15', 500], ['8x8', 300]], array_map(static fn (array $format): array => [$format['name'], $format['price']], $product->formats));
        self::assertSame([300, 'PRI-FOR'], [$product->sellingPrice, $product->reference]);
        self::assertSame(['Vert', 'Rouge'], $product->designVariants);
        self::assertSame('validated', $this->view($designId)->status);
    }

    public function testADesignWithoutVariantsBecomesOneProductPerCategoryInItsFormats(): void
    {
        $designId = $this->design('Forêt', [$this->print, $this->sticker]);
        self::getContainer()->get(AdjustRenditionHandler::class)(new AdjustRendition($designId, $this->view($designId)->renditions[0]['id'], 'Forêt', ['8x8' => 350]));

        self::assertSame(2, self::getContainer()->get(ValidateDesignHandler::class)($designId));
        $this->clear();

        $print = $this->product('Print Forêt');
        self::assertSame([['8x8'], 350], [$print->variants, $print->sellingPrice]);
        $sticker = $this->product('Sticker Forêt');
        self::assertSame([[], 400, 'STI-FOR'], [$sticker->variants, $sticker->sellingPrice, $sticker->reference]);
    }

    public function testDesignsCreatedInTheSameSecondComeLastCreatedFirst(): void
    {
        self::mockTime('2026-07-01 10:00');
        $first = $this->design('Forêt', [$this->print]);
        $second = $this->design('Lichen', [$this->print]);

        self::assertSame([$second, $first], array_column(self::getContainer()->get(ListDesignsHandler::class)()->standalone, 'id'));
    }

    public function testACollectionValidatesItsDesignsTogether(): void
    {
        $collectionId = (string) self::getContainer()->get(CreateCollectionHandler::class)('Sous-bois', 'Automne');
        $fern = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Fougère', $collectionId, null, [$this->sticker]));
        $moss = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Mousse', $collectionId, null, [$this->sticker]));

        self::assertSame(2, self::getContainer()->get(ValidateCollectionHandler::class)($collectionId));
        $this->clear();

        $board = self::getContainer()->get(ListDesignsHandler::class)();
        self::assertTrue($board->collections[0]['validated']);
        self::assertSame('validated', $this->view($fern)->status);
        self::assertSame('validated', $this->view($moss)->status);
    }

    public function testDesignsAndCollectionsCanBeMarkedAsWorkInProgress(): void
    {
        $collectionId = (string) self::getContainer()->get(CreateCollectionHandler::class)('Sous-bois', null);
        $designId = $this->design('Forêt', [$this->print]);

        self::getContainer()->get(WorkOnDesignHandler::class)($designId, false);
        self::getContainer()->get(WorkOnCollectionHandler::class)($collectionId, false);
        $this->clear();

        $board = self::getContainer()->get(ListDesignsHandler::class)();
        self::assertFalse($board->standalone[0]->current);
        self::assertFalse($board->collections[0]['current']);
    }

    public function testAnExistingProductGetsItsDesignThenANewRendition(): void
    {
        $productId = self::createProduct('Héron', 400, 60, ['Or'], $this->sticker);
        $designProduct = self::getContainer()->get(DesignProductHandler::class);

        $designId = (string) $designProduct($productId);
        $this->clear();

        self::assertSame(['id' => $designId, 'name' => 'Héron'], self::getContainer()->get(GetProductHandler::class)($productId)->design);
        self::assertSame(['validated', ['Or']], [$this->view($designId)->status, $this->view($designId)->variants]);

        self::getContainer()->get(DeclineDesignHandler::class)($designId, $this->print);
        self::assertSame(1, self::getContainer()->get(ValidateDesignHandler::class)($designId));
        $this->clear();

        self::assertSame(['15x15 · Or', '8x8 · Or'], $this->product('Print Héron')->variants);
        $this->expectException(ProductAlreadyDesigned::class);
        $designProduct($productId);
    }

    public function testWithdrawingTheLastPendingRenditionValidatesTheDesign(): void
    {
        $productId = self::createProduct('Héron', 400, 60, [], $this->sticker);
        $designId = (string) self::getContainer()->get(DesignProductHandler::class)($productId);
        $renditionId = (string) self::getContainer()->get(DeclineDesignHandler::class)($designId, $this->print);

        self::getContainer()->get(WithdrawRenditionHandler::class)($designId, $renditionId);
        $this->clear();

        $design = $this->view($designId);
        self::assertSame('validated', $design->status);
        self::assertFalse($design->current);
        self::assertNotNull($design->validatedAt);
    }

    public function testAProductJoinsADesignWhichGainsItsVariants(): void
    {
        $designId = $this->design('Mousse', [$this->sticker], ['Vert']);
        self::getContainer()->get(ValidateDesignHandler::class)($designId);
        $loose = self::createProduct('Héron', 500, 0, ['15x15 · vert', '15x15 · Ocre'], $this->print);
        $attach = self::getContainer()->get(AttachProductToDesignHandler::class);

        self::assertSame($designId, (string) $attach($loose, $designId));
        $this->clear();

        self::assertSame(['Vert', 'Ocre'], $this->view($designId)->variants);
        self::assertSame(['Vert', 'Ocre'], $this->product('Sticker Mousse')->variants);
        self::assertSame(['id' => $designId, 'name' => 'Mousse'], self::getContainer()->get(GetProductHandler::class)($loose)->design);
        self::assertSame([['name' => '15x15', 'price' => 500]], $this->view($designId)->renditions[1]['formats']);
    }

    public function testTheProductListShowsTheCollectionOfEachProductDesign(): void
    {
        $collectionId = (string) self::getContainer()->get(CreateCollectionHandler::class)('Sous-bois', null);
        $heron = self::createProduct('Héron', 400, 60, [], $this->sticker);
        $aigrette = self::createProduct('Aigrette', 400, 60, [], $this->sticker);
        $loutre = self::createProduct('Loutre', 400, 60, [], $this->sticker);
        self::getContainer()->get(DesignProductHandler::class)($heron, $collectionId);
        self::getContainer()->get(DesignProductHandler::class)($aigrette, $collectionId);
        self::getContainer()->get(DesignProductHandler::class)($loutre);
        $this->clear();

        $collections = [];
        foreach (self::getContainer()->get(ListProductsHandler::class)() as $product) {
            $collections[$product->name] = [$product->collectionId, $product->collectionName];
        }

        self::assertSame([$collectionId, 'Sous-bois'], $collections['Héron']);
        self::assertSame([$collectionId, 'Sous-bois'], $collections['Aigrette']);
        self::assertSame([null, null], $collections['Loutre']);
    }

    public function testTheCollectionsOfProductsAreOnlyThoseOfTheWorkspace(): void
    {
        self::actAsMemberOf('Autre atelier');
        $category = (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker')->id();
        $elsewhere = (string) Ulid::fromString(self::createProduct('Ailleurs', 400, categoryId: $category, reference: 'ELSEWHERE-STICKER'));
        self::getContainer()->get(DesignProductHandler::class)($elsewhere, (string) self::getContainer()->get(CreateCollectionHandler::class)('Ailleurs', null));
        self::assertArrayHasKey($elsewhere, self::getContainer()->get(DesignCollectionRepository::class)->byProduct());
        self::actAs($this->member);

        self::assertArrayNotHasKey($elsewhere, self::getContainer()->get(DesignCollectionRepository::class)->byProduct());
    }

    public function testRenamingAFormatRenamesItOnRenditionsAndACategoryADesignUsesStays(): void
    {
        $designId = $this->design('Forêt', [$this->print]);

        self::getContainer()->get(RenameCategoryVariantHandler::class)($this->print, '8x8', 'Carré');
        $this->clear();

        self::assertSame(['15x15', 'Carré'], array_column($this->view($designId)->renditions[0]['formats'], 'name'));
        $this->expectExceptionObject(new CategoryStillUsed('Print', 0, 1));
        self::getContainer()->get(DeleteCategoryHandler::class)($this->print);
    }

    public function testARenditionWithoutAFormatOfItsCategoryIsNeitherSavedNorValidated(): void
    {
        $designId = $this->design('Forêt', [$this->print]);
        $renditionId = $this->view($designId)->renditions[0]['id'];

        DomainExceptions::assertThrown(new VariantChoiceMissing('Print Forêt', 'Print'), static fn () => self::getContainer()->get(AdjustRenditionHandler::class)(new AdjustRendition($designId, $renditionId, 'Forêt', ['A0' => 100])));

        $loose = $this->design('Mousse', [$this->sticker]);
        self::getContainer()->get(CategoryRepository::class)->get(Ulid::fromString($this->sticker))->defineVariants(['mat']);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->clear();

        DomainExceptions::assertThrown(new VariantChoiceMissing('Sticker Mousse', 'Sticker'), static fn () => self::getContainer()->get(ValidateDesignHandler::class)($loose));
    }

    /**
     * @param list<string> $categoryIds
     * @param list<string> $variants
     */
    private function design(string $name, array $categoryIds, array $variants = []): string
    {
        $designId = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign($name, null, null, $categoryIds, $variants));
        $this->clear();

        return $designId;
    }

    private function product(string $displayName): ProductView
    {
        return array_column(self::getContainer()->get(ListProductsHandler::class)(), null, 'displayName')[$displayName];
    }

    private function view(string $designId): DesignView
    {
        return self::getContainer()->get(GetDesignHandler::class)($designId);
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
