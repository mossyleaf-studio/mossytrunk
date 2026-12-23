<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\AddDesignVariant\AddDesignVariantHandler;
use App\Design\Application\ArchiveDesignVariant\ArchiveDesignVariantHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\DesignView;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\RemoveDesignVariant\RemoveDesignVariantHandler;
use App\Design\Application\RenameDesignVariant\RenameDesignVariantHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Application\Variants\VariantHistory;
use App\Product\Domain\Exception\VariantInUse;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesCategories;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\DomainExceptions;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class DesignVariantsTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesCategories;
    use CreatesProducts;

    private string $print;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->print = self::createCategory('Print', ['15x15' => 500, '8x8' => 300]);
    }

    public function testAnAddedVariantIsOfferedInEveryFormatAndTheFirstTakesOverTheStock(): void
    {
        $design = $this->validated('Renard', []);
        $product = $this->product('Print Renard')->id;
        self::getContainer()->get(RestockHandler::class)(new Restock($product, '8x8', 3, 100));
        $this->clear();
        $add = self::getContainer()->get(AddDesignVariantHandler::class);

        $add($design, ' Vert ');
        $this->clear();
        $add($design, 'Rouge');
        $this->clear();

        $product = $this->product('Print Renard');
        self::assertSame(['15x15 · Vert', '15x15 · Rouge', '8x8 · Vert', '8x8 · Rouge'], $product->variants);
        self::assertSame(3, $product->onHand);
        self::assertSame(['8x8 · Vert' => 3], array_filter(array_column($product->stock, 'onHand', 'variant')));
        self::assertSame(['Vert', 'Rouge'], $this->view($design)->variants);
    }

    public function testARenamedVariantIsRenamedOnTheProductsTheirPastOrdersAndTheDiscounts(): void
    {
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $design = $this->validated('Renard', ['Vert', 'Rouge']);
        $print = $this->product('Print Renard')->id;
        self::getContainer()->get(RestockHandler::class)(new Restock($print, '8x8 · Vert', 3, 100));
        $order = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($print, '8x8 · Vert', 1)]))->id();
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Verts', 100, DiscountRules::product($print, 1, '8x8 · Vert')));

        self::getContainer()->get(RenameDesignVariantHandler::class)($design, 'vert', ' Sapin ');
        $this->clear();

        self::assertSame(['Sapin', 'Rouge'], $this->view($design)->variants);
        $product = $this->product('Print Renard');
        self::assertSame(['15x15 · Sapin', '15x15 · Rouge', '8x8 · Sapin', '8x8 · Rouge'], $product->variants);
        self::assertSame(2, $product->onHand);
        self::assertSame(['Print Renard — 8x8 · Sapin'], array_column(self::getContainer()->get(GetOrderHandler::class)($order)->lines, 'label'));
        self::assertSame(['Print Renard · 8x8 · Sapin'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
    }

    public function testARenameReachesTheDiscountsOnTheCategoryUnlessAnotherProductKeepsTheLabel(): void
    {
        $design = $this->validated('Renard', ['Vert', 'Rouge']);
        self::createProduct('Loutre', 500, 0, ['8x8 · Rouge'], $this->print);
        $rules = self::getContainer()->get(CreateDiscountRuleHandler::class);
        $rules(DiscountRules::fixedPrice('Verts', 100, DiscountRules::category($this->print, 1, '8x8 · Vert')));
        $rules(DiscountRules::fixedPrice('Rouges', 100, DiscountRules::category($this->print, 1, '8x8 · Rouge')));
        $rename = self::getContainer()->get(RenameDesignVariantHandler::class);

        $rename($design, 'Vert', 'Sapin');
        $rename($design, 'Rouge', 'Brique');
        $this->clear();

        $names = array_merge(...array_map(DiscountRules::names(...), self::getContainer()->get(ListDiscountRulesHandler::class)()));
        sort($names);
        self::assertSame(['Print · 8x8 · Rouge', 'Print · 8x8 · Sapin'], $names);
    }

    public function testAnArchivedVariantIsNoLongerOfferedUntilRestored(): void
    {
        $design = $this->validated('Renard', ['Vert', 'Rouge']);
        $archive = self::getContainer()->get(ArchiveDesignVariantHandler::class);

        $archive($design, 'rouge', true);
        $this->clear();

        self::assertSame(['Rouge'], $this->view($design)->archivedVariants);
        $product = $this->product('Print Renard');
        self::assertCount(4, $product->variants);
        self::assertSame([['15x15 · Vert', '8x8 · Vert'], ['Vert']], [$product->activeVariants, $product->designVariants]);

        $archive($design, 'Rouge', false);
        $this->clear();

        self::assertCount(4, $this->product('Print Renard')->activeVariants);
        self::assertSame([], $this->view($design)->archivedVariants);
    }

    public function testAVariantArchivedInTheWorkshopIsNotSold(): void
    {
        $design = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Renard', null, null, [$this->print], ['Vert', 'Rouge']));
        self::getContainer()->get(ArchiveDesignVariantHandler::class)($design, 'Rouge', true);

        self::getContainer()->get(ValidateDesignHandler::class)($design);
        $this->clear();

        self::assertSame(['15x15 · Vert', '8x8 · Vert'], $this->product('Print Renard')->variants);
    }

    public function testARemovedVariantLeavesTheDesignAndItsProducts(): void
    {
        $design = $this->validated('Renard', ['Vert', 'Rouge']);
        $remove = self::getContainer()->get(RemoveDesignVariantHandler::class);

        $remove($design, 'rouge');
        $this->clear();

        self::assertSame(['Vert'], $this->view($design)->variants);
        self::assertSame(['15x15 · Vert', '8x8 · Vert'], $this->product('Print Renard')->variants);

        $remove($design, 'Vert');
        $this->clear();

        self::assertSame(['15x15', '8x8'], $this->product('Print Renard')->variants);
    }

    public function testAVariantADiscountTargetsStaysOnTheDesignAndItsProducts(): void
    {
        $design = $this->validated('Renard', ['Vert', 'Rouge']);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('Verts', 100, DiscountRules::category($this->print, 1, '8x8 · Vert')));
        $remove = self::getContainer()->get(RemoveDesignVariantHandler::class);

        DomainExceptions::assertThrown(new VariantInUse('Vert'), static fn () => $remove($design, 'vert'));
        $this->clear();

        self::assertSame(['Vert', 'Rouge'], $this->view($design)->variants);
        self::assertCount(4, $this->product('Print Renard')->variants);
    }

    public function testTheHistoryOfAVariantIsReadInEveryFormatAndOnlyInTheWorkspace(): void
    {
        $this->validated('Renard', ['Vert', 'Rouge']);
        $product = $this->product('Print Renard')->id;
        self::getContainer()->get(RestockHandler::class)(new Restock($product, '8x8 · Vert', 1, 100));
        $history = self::getContainer()->get(VariantHistory::class);

        self::assertTrue($history->holds([Ulid::fromString($product)], 'vert'));
        self::assertFalse($history->holds([Ulid::fromString($product)], 'Rouge'));
        self::actAsMemberOf('Autre atelier');
        self::assertFalse(self::getContainer()->get(VariantHistory::class)->holds([Ulid::fromString($product)], 'Vert'));
    }

    /**
     * @param list<string> $variants
     */
    private function validated(string $name, array $variants): string
    {
        $designId = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign($name, null, null, [$this->print], $variants));
        self::getContainer()->get(ValidateDesignHandler::class)($designId);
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
