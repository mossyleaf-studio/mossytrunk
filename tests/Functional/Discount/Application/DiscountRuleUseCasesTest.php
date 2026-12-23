<?php

declare(strict_types=1);

namespace App\Tests\Functional\Discount\Application;

use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\CreateFormat\CreateFormat;
use App\Design\Application\CreateFormat\CreateFormatHandler;
use App\Design\Application\DeleteCollection\DeleteCollectionHandler;
use App\Design\Application\DeleteFormat\DeleteFormatHandler;
use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Design\Application\UpdateCollection\UpdateCollectionHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\DeleteDiscountRule\DeleteDiscountRuleHandler;
use App\Discount\Application\DiscountRuleDefinition;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Discount\Application\StartDiscountRule\StartDiscountRuleHandler;
use App\Discount\Application\StopDiscountRule\StopDiscountRuleHandler;
use App\Discount\Application\UpdateDiscountRule\UpdateDiscountRuleHandler;
use App\Discount\Domain\Exception\DiscountNotRunning;
use App\Discount\Domain\Exception\OnlyEligibleCollection;
use App\Discount\Domain\Exception\OnlyEligibleFormat;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\PreviewOrder\PreviewOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\UpdateCategory\UpdateCategoryHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Exception\NotFound;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\DomainExceptions;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DiscountRuleUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testDiscountRuleLifecycle(): void
    {
        $create = self::getContainer()->get(CreateProductHandler::class);
        $sticker = (string) self::createProduct('Sticker', 400);
        $bigSticker = (string) self::createProduct('Sticker XL', 600);

        $id = (string) self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition(
            '3 stickers pour 10 €',
            [DiscountRules::product($sticker, 3)],
            'fixedPrice',
            1_000,
        ));
        self::getContainer()->get(UpdateDiscountRuleHandler::class)($id, new DiscountRuleDefinition(
            'Sticker et sticker XL : −10 %',
            [DiscountRules::product($sticker, 1), DiscountRules::product($bigSticker, 1)],
            'percentOff',
            1_000,
            '2026-07-01',
            '2026-07-31',
        ));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $rule = self::getContainer()->get(ListDiscountRulesHandler::class)()[0];
        self::assertSame('Sticker et sticker XL : −10 %', $rule->name);
        self::assertSame(['kind' => 'percentOff', 'value' => 1_000], $rule->action);
        self::assertSame(['2026-07-01', '2026-07-31'], [$rule->startsOn, $rule->endsOn]);
        self::assertSame('expired', $rule->status);
        self::assertSame([['Sticker', 1], ['Sticker XL', 1]], array_map(static fn (array $c): array => [$c['targets'][0]['name'], $c['quantity']], $rule->conditions));

        self::getContainer()->get(DeleteDiscountRuleHandler::class)($id);
        self::assertSame([], self::getContainer()->get(ListDiscountRulesHandler::class)());
    }

    public function testAReloadedRuleThatStartedYesterdayCanBeStopped(): void
    {
        $sticker = (string) self::createProduct('Sticker', 400);
        $yesterday = BusinessTime::midnightOf(new \DateTimeImmutable())->modify('-1 day')->format('Y-m-d');
        $id = (string) self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition(
            '3 stickers pour 10 €',
            [DiscountRules::product($sticker, 3)],
            'fixedPrice',
            1_000,
            $yesterday,
        ));
        self::getContainer()->get('doctrine')->getManager()->clear();

        self::getContainer()->get(StopDiscountRuleHandler::class)($id);
        self::getContainer()->get('doctrine')->getManager()->clear();

        self::assertSame($yesterday, self::getContainer()->get(ListDiscountRulesHandler::class)()[0]->endsOn);
    }

    public function testStartingARunningRuleChangesNothing(): void
    {
        $id = $this->createRule(null, null);

        self::getContainer()->get(StartDiscountRuleHandler::class)($id);
        self::getContainer()->get('doctrine')->getManager()->clear();

        $rule = self::getContainer()->get(ListDiscountRulesHandler::class)()[0];
        self::assertSame(['running', null, null], [$rule->status, $rule->startsOn, $rule->endsOn]);
    }

    public function testOnlyARunningRuleCanBeStopped(): void
    {
        $upcoming = $this->createRule('2099-01-01', null);

        DomainExceptions::assertThrown(new DiscountNotRunning('Lot'), static fn () => self::getContainer()->get(StopDiscountRuleHandler::class)($upcoming));
    }

    private function createRule(?string $startsOn, ?string $endsOn): string
    {
        $sticker = (string) self::createProduct('Sticker', 400);

        return (string) self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition(
            'Lot',
            [DiscountRules::product($sticker, 3)],
            'fixedPrice',
            1_000,
            $startsOn,
            $endsOn,
        ));
    }

    public function testUnknownProductIsRejected(): void
    {
        $this->expectException(NotFound::class);

        self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition(
            'Lot',
            [DiscountRules::product('01K00000000000000000000000', 3)],
            'fixedPrice',
            1_000,
        ));
    }

    public function testADiscountOnA3PrintsOnlyAppliesToA3Lines(): void
    {
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print', variants: ['A4', 'A3'])->id();
        $foret = self::createProduct('Forêt', 1_500, variants: ['A4', 'A3'], categoryId: $print);
        $lac = self::createProduct('Lac', 1_500, variants: ['A3'], categoryId: $print);
        $rule = (string) self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition('−3 € sur les prints A3', [DiscountRules::category($print, 1, 'a3')], 'amountOff', 300));
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));

        $order = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(
            new \DateTimeImmutable('2030-03-14 12:00'),
            [new RequestedLine($foret, 'A3', 1), new RequestedLine($foret, 'A4', 2), new RequestedLine($lac, 'A3', 1)],
        ))->id();

        $view = self::getContainer()->get(GetOrderHandler::class)($order);
        self::assertSame([['label' => '−3 € sur les prints A3 ×2', 'amount' => 600, 'ruleId' => $rule]], $view->discounts);
        self::assertSame(6_000 - 600, $view->total);
        self::assertSame(['Print · A3'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
    }

    public function testThreeProductsChosenAmongSeveralProductsAndCategoriesAreDiscounted(): void
    {
        $prints = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print', variants: ['8x8', '15x15'])->id();
        $zines = (string) self::getContainer()->get(CreateCategoryHandler::class)('Zine')->id();
        $mossy = self::createProduct('Mossy', 600, variants: ['15x15'], categoryId: $prints);
        $eevee = self::createProduct('Évoli', 400, variants: ['8x8'], categoryId: $prints);
        $zine = self::createProduct('Sous-bois', 1_000, categoryId: $zines);
        $rule = (string) self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition(
            '3 prints Mossy ou Évoli : −2 €',
            [DiscountRules::anyOf(3, DiscountRules::productTarget($mossy), DiscountRules::productTarget($eevee, '8x8'))],
            'amountOff',
            200,
        ));
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));

        $order = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(
            new \DateTimeImmutable('2030-03-14 12:00'),
            [new RequestedLine($mossy, '15x15', 1), new RequestedLine($eevee, '8x8', 2), new RequestedLine($zine, null, 1)],
        ))->id();

        self::assertSame([['label' => '3 prints Mossy ou Évoli : −2 €', 'amount' => 200, 'ruleId' => $rule]], self::getContainer()->get(GetOrderHandler::class)($order)->discounts);
        self::assertSame(['Print Mossy / Print Évoli · 8x8'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
    }

    public function testADiscountOnACategoryOfOneCollectionOnlyAppliesToItsProductsOfThatCollection(): void
    {
        $stickers = (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker')->id();
        $format = (string) self::getContainer()->get(CreateFormatHandler::class)(new CreateFormat('Sticker 5 cm', $stickers, 400))->id();
        $eeveeCollection = (string) self::getContainer()->get(CreateCollectionHandler::class)('Eevee', null);
        $eevee = self::createProduct('Évoli', 400, categoryId: $stickers);
        $sylveon = self::createProduct('Nymphali', 400, categoryId: $stickers);
        $mossy = self::createProduct('Mossy', 500, categoryId: $stickers);
        self::getContainer()->get(DesignProductHandler::class)($eevee, $format, $eeveeCollection);
        self::getContainer()->get(DesignProductHandler::class)($sylveon, $format, $eeveeCollection);
        $rule = (string) self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition(
            '1 sticker Eevee : −1 €',
            [DiscountRules::anyOf(1, DiscountRules::categoryTarget($stickers, collectionId: $eeveeCollection))],
            'amountOff',
            100,
        ));

        $preview = self::getContainer()->get(PreviewOrderHandler::class)(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($eevee, null, 1), new RequestedLine($sylveon, null, 1), new RequestedLine($mossy, null, 2)]);

        self::assertSame([['label' => '1 sticker Eevee : −1 € ×2', 'amount' => 200, 'ruleId' => $rule]], $preview->discounts);
        self::assertSame(['Sticker · Eevee'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
        DomainExceptions::assertThrown(
            new OnlyEligibleCollection('1 sticker Eevee : −1 €', 'Eevee'),
            static fn () => self::getContainer()->get(DeleteCollectionHandler::class)($eeveeCollection),
        );
    }

    public function testADiscountOnAFormatOnlyAppliesToTheProductsMadeOnItAndKeepsTheFormat(): void
    {
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print')->id();
        $square = (string) self::getContainer()->get(CreateFormatHandler::class)(new CreateFormat('15x15', $print, 500))->id();
        $small = (string) self::getContainer()->get(CreateFormatHandler::class)(new CreateFormat('8x8', $print, 300))->id();
        $foret = self::createProduct('Forêt', 500, categoryId: $print);
        $lac = self::createProduct('Lac', 300, categoryId: $print);
        self::getContainer()->get(DesignProductHandler::class)($foret, $square, null);
        self::getContainer()->get(DesignProductHandler::class)($lac, $small, null);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition(
            '−1 € sur les 15x15',
            [DiscountRules::anyOf(1, DiscountRules::formatTarget($square))],
            'amountOff',
            100,
        ));

        $preview = self::getContainer()->get(PreviewOrderHandler::class)(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($foret, null, 2), new RequestedLine($lac, null, 1)]);

        self::assertSame([200], array_column($preview->discounts, 'amount'));
        self::assertSame(['Print · 15x15'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
    }

    public function testTheOnlyFormatOfADiscountCannotBeDeleted(): void
    {
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print')->id();
        $square = (string) self::getContainer()->get(CreateFormatHandler::class)(new CreateFormat('15x15', $print, 500))->id();
        self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition('Lot', [DiscountRules::anyOf(1, DiscountRules::formatTarget($square))], 'amountOff', 100));

        $eevee = (string) self::getContainer()->get(CreateCollectionHandler::class)('Eevee', null);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition('Lot Eevee', [DiscountRules::anyOf(1, DiscountRules::formatTarget($square, $eevee))], 'amountOff', 100));

        DomainExceptions::assertThrown(
            new OnlyEligibleCollection('Lot Eevee', 'Eevee'),
            static fn () => self::getContainer()->get(DeleteCollectionHandler::class)($eevee),
        );
        DomainExceptions::assertThrown(
            new OnlyEligibleFormat('Lot', '15x15'),
            static fn () => self::getContainer()->get(DeleteFormatHandler::class)($square),
        );
    }

    public function testListedTargetsShowTheNamesTheyHaveNow(): void
    {
        $stickers = (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker')->id();
        $collection = (string) self::getContainer()->get(CreateCollectionHandler::class)('Eevee', null);
        $mug = self::createProduct('Mug', 500);
        self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition(
            'Lot',
            [DiscountRules::product($mug, 1), DiscountRules::anyOf(1, DiscountRules::categoryTarget($stickers, collectionId: $collection))],
            'amountOff',
            100,
        ));

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($mug, 'Tasse', 500, []));
        self::getContainer()->get(UpdateCategoryHandler::class)($stickers, 'Autocollant', '#2f7f7a');
        self::getContainer()->get(UpdateCollectionHandler::class)($collection, 'Pikachu', null);
        self::getContainer()->get('doctrine')->getManager()->clear();

        $targets = array_merge(...array_column(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]->conditions, 'targets'));
        self::assertSame(['Tasse', 'Autocollant · Pikachu'], array_column($targets, 'name'));
        self::assertSame([null, 'Pikachu'], array_column($targets, 'collectionName'));
    }

    public function testAManualRuleIsSavedWithNoConditionEvenOnAnUnknownVariant(): void
    {
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print', variants: ['A4'])->id();

        self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition('Cadeau', [DiscountRules::category($print, 1, 'A3')], 'percentOff', 1_000, manual: true));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $rule = self::getContainer()->get(ListDiscountRulesHandler::class)()[0];
        self::assertTrue($rule->manual);
        self::assertSame([], $rule->conditions);
    }
}
