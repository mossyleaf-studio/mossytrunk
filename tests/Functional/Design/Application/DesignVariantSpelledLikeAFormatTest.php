<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\ArchiveDesignVariant\ArchiveDesignVariantHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\RemoveDesignVariant\RemoveDesignVariantHandler;
use App\Design\Application\RenameDesignVariant\RenameDesignVariantHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ExternalLine;
use App\Integration\Application\ImportSales\ExternalItemCreator;
use App\Integration\Application\ImportSales\ExternalItemMatcher;
use App\Integration\Application\ImportSales\ExternalItemResolutionContext;
use App\Integration\Application\ImportSales\ExternalItemVariantResolver;
use App\Integration\Application\ImportSales\ImportedCatalogues;
use App\Integration\Application\LinePrices;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CategoryFormats;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\OfferedVariants;
use App\Product\Application\UpdateCategory\UpdateCategoryHandler;
use App\Product\Application\Variants\RenameCategoryVariantHandler;
use App\Product\Application\Variants\VariantHistory;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\SellsTheFormatAlone;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

final class DesignVariantSpelledLikeAFormatTest extends KernelTestCase
{
    use ActsAsUser;
    use SellsTheFormatAlone;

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

    public function testRenamingAVariantNeverRenamesTheFormatSoldAloneUnderItsName(): void
    {
        $design = $this->sellingTheFormatAloneToo();

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, '8x8', 'Bleu');
        $this->clear();

        $renard = $this->product('Carte Renard');
        self::assertSame(['15x15 · Bleu', '8x8'], $renard->variants);
        self::assertSame(['15x15 · Bleu' => 3, '8x8' => 4], array_filter(array_column($renard->stock, 'onHand', 'variant')));
    }

    public function testRenamingAVariantLeavesPastOrdersAndDiscountsOfTheFormatAlone(): void
    {
        $design = $this->sellingTheFormatAloneToo();
        $product = $this->product('Carte Renard');
        $category = (string) $product->categoryId;
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $order = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($product->id, '8x8', 1), new RequestedLine($product->id, '15x15 · 8x8', 1)]))->id();
        $rules = self::getContainer()->get(CreateDiscountRuleHandler::class);
        $rules(DiscountRules::fixedPrice('Produit', 100, DiscountRules::product($product->id, 1, '8x8')));
        $rules(DiscountRules::fixedPrice('Catégorie', 100, DiscountRules::category($category, 1, '8x8')));

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, '8x8', 'Bleu');
        $this->clear();

        self::assertSame(['Carte Renard — 8x8', 'Carte Renard — 15x15 · Bleu'], array_column(self::getContainer()->get(GetOrderHandler::class)($order)->lines, 'label'));
        $names = array_merge(...array_map(DiscountRules::names(...), self::getContainer()->get(ListDiscountRulesHandler::class)()));
        sort($names);
        self::assertSame(['Carte Renard · 8x8', 'Carte · 8x8'], $names);
    }

    public function testRemovingAVariantIgnoresTheDiscountsOnTheCombinationsOfTheFormatOfItsName(): void
    {
        $design = $this->sellingTheFormatAloneToo(combinedStock: 0);
        $category = $this->product('Carte Renard')->categoryId;
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Mat', 100, DiscountRules::category($category, 1, '8x8 · mat')));

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, '8x8');
        $this->clear();

        self::assertSame([], $this->view($design)->variants);
    }

    public function testRemovingAFormatIgnoresTheDiscountsOnTheVariantOfItsName(): void
    {
        $category = self::createCategory('Mug', ['petit' => 500, 'mat' => 500]);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Mat', 100, DiscountRules::category($category, 1, 'petit · mat')));

        self::getContainer()->get(UpdateCategoryHandler::class)($category, 'Mug', '#5b7f3a', null, ['petit']);
        $this->expectExceptionObject(new VariantInUse('petit'));

        self::getContainer()->get(UpdateCategoryHandler::class)($category, 'Mug', '#5b7f3a', null, []);
    }

    public function testRemovingAVariantIgnoresTheDiscountsOnTheFormatOfItsName(): void
    {
        $design = $this->sellingTheFormatAloneToo(combinedStock: 0);
        $product = $this->product('Carte Renard')->id;
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Produit', 100, DiscountRules::product($product, 1, '8x8')));

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, '8x8');
        $this->clear();

        self::assertContains('8x8', $this->product('Carte Renard')->variants);
        self::assertSame(['Carte Renard · 8x8'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
    }

    public function testAProductWhoseCategoryLacksTheFormatStillHasItsVariantRenamed(): void
    {
        $carte = self::createCategory('Carte', ['15x15' => 500]);
        $badge = self::createCategory('Badge', ['' => 300]);
        $design = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Renard', null, null, [$carte, $badge], ['8x8']));
        self::getContainer()->get(ValidateDesignHandler::class)($design);
        $this->clear();
        self::getContainer()->get(UpdateCategoryHandler::class)($carte, 'Carte', '#5b7f3a', null, ['15x15', '8x8']);
        $this->sellAs($this->product('Carte Renard')->id, 'Carte Renard', $carte, ['15x15 · 8x8', '8x8']);
        $alone = $this->product('Badge Renard')->id;
        self::getContainer()->get(RestockHandler::class)(new Restock($alone, '8x8', 2, 100));
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Badge', 100, DiscountRules::product($alone, 1, '8x8')));

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, '8x8', 'Bleu');
        $this->clear();

        self::assertSame(['15x15 · Bleu', '8x8'], $this->product('Carte Renard')->variants);
        $renamed = $this->product('Badge Renard');
        self::assertSame(['Bleu'], $renamed->variants);
        self::assertSame(['Bleu' => 2], array_filter(array_column($renamed->stock, 'onHand', 'variant')));
        self::assertSame(['Badge Renard · Bleu'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
    }

    public function testArchivingAVariantKeepsTheFormatSoldAloneUnderItsNameOffered(): void
    {
        $design = $this->sellingTheFormatAloneToo();

        self::getContainer()->get(ArchiveDesignVariantHandler::class)($design, '8x8', true);
        $this->clear();
        self::assertSame(['8x8'], $this->product('Carte Renard')->activeVariants);

        self::getContainer()->get(ArchiveDesignVariantHandler::class)($design, '8x8', false);
        $this->clear();

        $renard = $this->product('Carte Renard');
        self::assertSame(['15x15 · 8x8', '8x8'], $renard->activeVariants);
        self::assertSame(7, $renard->onHand);
    }

    public function testRemovingAVariantKeepsTheFormatSoldAndStockedAloneUnderItsName(): void
    {
        $design = $this->sellingTheFormatAloneToo(combinedStock: 0);

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, '8x8');
        $this->clear();

        $renard = $this->product('Carte Renard');
        self::assertContains('8x8', $renard->variants);
        self::assertNotContains('15x15 · 8x8', $renard->variants);
        self::assertSame(['8x8' => 4], array_filter(array_column($renard->stock, 'onHand', 'variant')));
    }

    public function testAVariantStockedWithAFormatIsStillHeld(): void
    {
        $this->sellingTheFormatAloneToo();
        $product = Ulid::fromString($this->product('Carte Renard')->id);

        self::assertTrue(self::getContainer()->get(VariantHistory::class)->holds([$product], '8x8', true));
    }

    public function testADiscountOnTheCombinationStillKeepsTheVariant(): void
    {
        $design = $this->sellingTheFormatAloneToo(combinedStock: 0);
        $product = $this->product('Carte Renard')->id;
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Produit', 100, DiscountRules::product($product, 1, '15x15 · 8x8')));

        $this->expectExceptionObject(new VariantInUse('8x8'));

        self::getContainer()->get(RemoveDesignVariantHandler::class)($design, '8x8');
    }

    public function testASalesImportOfTheVariantNameAloneMakesItAFormatBesideTheCombination(): void
    {
        $category = self::createCategory('Carte', ['15x15' => 500]);
        $design = $this->validated('Renard', $category, ['8x8']);
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
        $context = new ExternalItemResolutionContext(self::getContainer()->get(ImportedCatalogues::class)->create(), LinePrices::MayBeDiscounted, null, null);
        $line = new ExternalLine('renard 8x8', 'Carte Renard', Money::cents(700), 1, '8x8');
        $resolver = new ExternalItemVariantResolver(new MockClock());
        self::assertNull((new ExternalItemMatcher($resolver))->match($context, 'Carte Renard', '8x8', $line));

        (new ExternalItemCreator($resolver, new OfferedVariants(new CategoryFormats(self::getContainer()->get(ProductRepository::class), new MockClock())), new MockClock()))->create($context, 'Carte Renard', '8x8', $line);
        self::getContainer()->get(Transaction::class)->saveChanges();
        $this->clear();

        self::assertSame(['15x15 · 8x8', '8x8'], $this->product('Carte Renard')->variants);
        self::assertSame(['15x15', '8x8'], array_column(self::getContainer()->get(ListCategoriesHandler::class)(), 'variants', 'name')['Carte']);

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, '8x8', 'Bleu');
        $this->clear();

        self::assertSame(['15x15 · Bleu', '8x8'], $this->product('Carte Renard')->variants);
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
