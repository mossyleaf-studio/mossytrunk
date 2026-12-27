<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reference\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\DeleteOrder\DeleteOrderHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ProductReferenceGenerator;
use App\Product\Application\SuggestProductReference\SuggestProductReferenceHandler;
use App\Product\Domain\CategoryRepository;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Purchasing\Domain\SupplierOrderRepository;
use App\Reference\Application\ChangeReferenceFormat\ChangeReferenceFormat;
use App\Reference\Application\ChangeReferenceFormat\ChangeReferenceFormatHandler;
use App\Reference\Application\ListReferenceFormats\ListReferenceFormatsHandler;
use App\Reference\Application\PreviewReferenceFormat\PreviewReferenceFormatHandler;
use App\Reference\Domain\Exception\UnknownReferenceToken;
use App\Reference\Domain\ReferenceKind;
use App\Reference\Infrastructure\Persistence\Doctrine\DoctrineProductReferences;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DomainExceptions;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class ReferenceUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;
    private string $sticker;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        self::getContainer()->get(ScheduleEventHandler::class)(
            new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')),
        );
        $this->sticker = self::createProduct('Sticker', 400);
    }

    public function testEachKindListsItsFormatTagsExampleAndExistingItems(): void
    {
        $this->place('2026-07-10 15:00');

        $formats = array_column(self::getContainer()->get(ListReferenceFormatsHandler::class)(), null, 'kind');

        self::assertSame(['order', 'supplier_order', 'product'], array_keys($formats));
        $order = $formats['order'];
        self::assertSame(['CMD-{date}-{random}', 'CMD-{date}-{random}', 1], [$order->template, $order->defaultTemplate, $order->existing]);
        self::assertContains('time', $order->tokens);
        self::assertMatchesRegularExpression('/^CMD-\d{8}-[0-9A-Z]{6}$/', $order->example);
        $product = $formats['product'];
        self::assertSame(['PRI-FOR', 1], [$product->example, $product->existing]);
        self::assertSame(['category', 'name', 'date', 'year', 'month', 'day', 'number', 'random'], $product->tokens);
    }

    public function testANewFormatAppliesToFutureCreationsOnly(): void
    {
        $before = $this->place('2026-07-10 15:00');

        $renamed = $this->change(ReferenceKind::Order, 'V{year}-{number:4}', applyToExisting: false);
        $first = $this->place('2026-07-11 10:00');
        $second = $this->place('2026-07-09 10:00');

        self::assertSame(0, $renamed);
        self::assertSame(['V2026-0001', 'V2026-0002'], [$first->reference(), $second->reference()]);
        self::assertMatchesRegularExpression('/^CMD-20260710-/', $this->orders()->get($before->id())->reference());
    }

    public function testApplyingToExistingItemsRenumbersThemOldestFirst(): void
    {
        $late = $this->place('2026-07-11 10:00');
        $early = $this->place('2026-07-09 10:00');
        $middle = $this->place('2026-07-10 10:00');

        self::assertSame(3, $this->change(ReferenceKind::Order, 'C-{date}-{number:3}', applyToExisting: true));
        self::assertSame(['C-20260709-001', 'C-20260710-002', 'C-20260711-003'], $this->referencesOf($early, $middle, $late));

        self::getContainer()->get(DeleteOrderHandler::class)((string) $early->id());
        self::assertSame(2, $this->change(ReferenceKind::Order, 'C-{date}-{number:3}', applyToExisting: true), 'references shift down onto the ones the others still held');
        self::assertSame(['C-20260710-001', 'C-20260711-002'], $this->referencesOf($middle, $late));
        self::assertSame('C-20260712-003', $this->place('2026-07-12 10:00')->reference());
    }

    public function testSupplierOrdersAndProductsFollowTheirOwnFormat(): void
    {
        $supplierId = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $this->change(ReferenceKind::SupplierOrder, 'ACHAT/{year:2}{month}/{number:2}', applyToExisting: false);
        $orderId = self::getContainer()->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplierId, new \DateTimeImmutable('2026-09-01'), [new PurchaseLine($this->sticker, null, 10, 1_000)], 0, 0));
        self::assertSame('ACHAT/2609/01', self::getContainer()->get(SupplierOrderRepository::class)->get($orderId)->reference());

        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print')->id();
        self::createProduct('Forêt', 1_500, categoryId: $print);
        self::assertSame('PRI-FOR-2', self::getContainer()->get(SuggestProductReferenceHandler::class)(Ulid::fromString($print), 'Forêt'));

        $this->change(ReferenceKind::Product, 'P{number:3}-{name}', applyToExisting: true);
        self::assertEqualsCanonicalizing(['P001-STI', 'P002-FOR'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'reference'));
        self::assertSame('P003-RIV', self::getContainer()->get(SuggestProductReferenceHandler::class)(null, 'Rivière'));
    }

    /**
     * @param list<string> $used
     */
    #[DataProvider('usedReferences')]
    public function testTheFirstFreeReferenceIsGiven(array $used, string $expected): void
    {
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print')->id();
        foreach ($used as $index => $reference) {
            self::createProduct("Article $index", 100, categoryId: $print, reference: $reference);
        }

        self::assertSame($expected, self::getContainer()->get(SuggestProductReferenceHandler::class)(Ulid::fromString($print), 'Forêt'));
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function usedReferences(): iterable
    {
        yield 'nothing used' => [[], 'PRI-FOR'];
        yield 'base used' => [['PRI-FOR'], 'PRI-FOR-2'];
        yield 'gap filled' => [['PRI-FOR', 'PRI-FOR-3'], 'PRI-FOR-2'];
        yield 'only a suffix used' => [['PRI-FOR-2'], 'PRI-FOR'];
        yield 'same start or other case' => [['PRI-FORET', 'PRI-FOR-2-BIS', 'PRI-FOR-02', 'pri-for'], 'PRI-FOR'];
    }

    public function testOnlyTheReferencesStartingWithTheTextAreRead(): void
    {
        foreach (['A_B', 'A_B-2', 'AXB', 'Z-A_B'] as $index => $reference) {
            self::createProduct("Article $index", 100, reference: $reference);
        }

        self::assertEqualsCanonicalizing(['A_B', 'A_B-2'], self::getContainer()->get(DoctrineProductReferences::class)->referencesStartingWith('A_B'));
    }

    public function testTwoReferencesIssuedBeforeSavingAreDifferent(): void
    {
        $category = self::getContainer()->get(CategoryRepository::class)->get(self::getContainer()->get(CreateCategoryHandler::class)('Print')->id());
        $references = self::getContainer()->get(ProductReferenceGenerator::class);

        self::assertSame(['PRI-FOR', 'PRI-FOR-2'], [$references->generate($category, 'Forêt'), $references->generate($category, 'Forêt')]);
    }

    public function testAUsedNumberOutsideTheStartAlreadyReadIsSkipped(): void
    {
        $this->change(ReferenceKind::Product, 'P{number:3}', applyToExisting: false);
        self::createProduct('First', 100, reference: 'P001');
        self::createProduct('Second', 100, reference: 'P002');

        self::assertSame('P003', self::getContainer()->get(SuggestProductReferenceHandler::class)(null, 'Forêt'));
    }

    public function testThePreviewShowsTheNextReferenceAndRejectsAnInvalidTemplate(): void
    {
        $preview = self::getContainer()->get(PreviewReferenceFormatHandler::class);

        self::assertSame('PRI-FOR-0001', $preview(ReferenceKind::Product, '{category}-{name}-{number:4}'));
        DomainExceptions::assertThrown(new UnknownReferenceToken('name'), static fn () => $preview(ReferenceKind::Order, '{name}'));
    }

    public function testFormatsBelongToTheirWorkspace(): void
    {
        $this->change(ReferenceKind::Order, 'A{number}', applyToExisting: false);
        self::assertSame('A1', $this->place('2026-07-10 15:00')->reference());

        self::actAsMemberOf('Autre atelier');
        $formats = array_column(self::getContainer()->get(ListReferenceFormatsHandler::class)(), null, 'kind');
        $order = $formats['order'];
        self::assertSame(['CMD-{date}-{random}', 0], [$order->template, $order->existing]);
    }

    private function change(ReferenceKind $kind, string $template, bool $applyToExisting): int
    {
        $renamed = self::getContainer()->get(ChangeReferenceFormatHandler::class)(new ChangeReferenceFormat($kind, $template, $applyToExisting));
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return $renamed;
    }

    private function place(string $localTime): Order
    {
        return self::getContainer()->get(PlaceOrderHandler::class)(
            new PlaceOrder(new \DateTimeImmutable($localTime, new \DateTimeZone('Europe/Paris')), [new RequestedLine($this->sticker, null, 1)]),
        );
    }

    /**
     * @return list<string>
     */
    private function referencesOf(Order ...$orders): array
    {
        return array_map(fn (Order $order): string => $this->orders()->get($order->id())->reference(), array_values($orders));
    }

    private function orders(): OrderRepository
    {
        return self::getContainer()->get(OrderRepository::class);
    }
}
