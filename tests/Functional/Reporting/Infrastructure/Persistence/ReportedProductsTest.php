<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reporting\Infrastructure\Persistence;

use App\Identity\Domain\Workspace;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\SellingPriceChange;
use App\Reporting\Application\ReportedProducts;
use App\Reporting\Domain\ReportedProduct;
use App\Reporting\Domain\StockPotential;
use App\Shared\Domain\ContributionRates;
use App\Shared\Domain\Money;
use App\Stock\Application\ProductStock;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\ProductStockSetting;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockRepository;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\TestMoment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ReportedProductsTest extends KernelTestCase
{
    use ActsAsUser;

    private Workspace $workspace;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->workspace = self::actAsMemberOf()->workspace();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testArticlesAreDescribedAndOrderedByCategoryThenName(): void
    {
        $prefixed = Category::create($this->workspace, 'Zine', 'ZIN');
        $prefixed->prefixNames(true);
        $plain = Category::create($this->workspace, 'Affiche', 'AFF');
        $plain->prefixNames(false);
        $archivedCategory = Category::create($this->workspace, 'Badge', 'BAD');
        $archivedCategory->prefixNames(false);
        $archivedCategory->archive(new \DateTimeImmutable('2026-01-01'));
        $archivedItself = Product::create($this->workspace, 'AFF-2', 'Brume', Money::cents(1_200), $plain, TestMoment::get());
        $archivedItself->archive(new \DateTimeImmutable('2026-01-01'));
        $supply = Product::supply($this->workspace, 'POC', 'Pochette', $plain, TestMoment::get());
        $this->persist($prefixed, $plain, $archivedCategory, $archivedItself, $supply, Product::create($this->workspace, 'ZIN-1', 'Forêt', Money::cents(900), $prefixed, TestMoment::get()), Product::create($this->workspace, 'AFF-1', 'Aurore', Money::cents(1_500), $plain, TestMoment::get()), Product::create($this->workspace, 'BAD-1', 'Pin', Money::cents(400), $archivedCategory, TestMoment::get()));

        $articles = self::getContainer()->get(ReportedProducts::class)->articles();

        self::assertSame(
            [['Aurore', 'Affiche', false], ['Brume', 'Affiche', true], ['Pin', 'Badge', true], ['Zine Forêt', 'Zine', false]],
            array_map(static fn (ReportedProduct $product): array => [$product->name, $product->categoryName, $product->isArchived], $articles),
        );
        self::assertSame($plain->id()->toRfc4122(), $articles[0]->categoryId->toRfc4122());
        self::assertSame([false, false, false, false], array_map(static fn (ReportedProduct $product): bool => $product->isSupply, $articles));
    }

    public function testStockLeftMatchesWhatTheEntitiesGive(): void
    {
        $category = Category::create($this->workspace, 'Affiche', 'AFF');
        $category->prefixNames(false);
        $print = Product::create($this->workspace, 'AFF-1', 'Forêt', Money::cents(1_500), $category, TestMoment::get(), ['A5', 'A4']);
        $sticker = Product::create($this->workspace, 'AFF-2', 'Mousse', Money::cents(300), $category, TestMoment::get());
        $tote = Product::create($this->workspace, 'AFF-3', 'Tote', Money::cents(1_500), $category, TestMoment::get(), ['Noir']);
        $empty = Product::create($this->workspace, 'AFF-4', 'Vide', Money::cents(500), $category, TestMoment::get());
        $large = Product::create($this->workspace, 'AFF-5', 'Grand lot', Money::cents(100), $category, TestMoment::get());

        $partly = StockItem::open($print, 'A5');
        $partly->receive(3, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $partly->withdraw(1, Money::cents(333));
        $several = StockItem::open($print, 'A4');
        $several->receive(10, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-06-01'));
        $several->receive(7, Money::cents(1_001), LotOrigin::Purchase, new \DateTimeImmutable('2026-05-01'));
        $several->withdraw(12, Money::cents(100));
        $negative = StockItem::open($sticker, null);
        $negative->receive(1, Money::cents(100), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-02'));
        $negative->withdraw(3, Money::cents(100));
        $noLot = StockItem::open($empty, null);
        $forgotten = StockItem::open($tote, 'Noir');
        $forgotten->receive(2, Money::cents(1_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $tote->removeVariant('Noir');
        $big = StockItem::open($large, null);
        $big->receive(100_000, Money::cents(100_000), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $big->withdraw(50_000, Money::cents(1));
        $this->persist($category, $print, $sticker, $tote, $empty, $large, $partly, $several, $negative, $noLot, $forgotten, $big);

        $articles = self::getContainer()->get(ReportedProducts::class)->articles();

        self::assertCount(5, $articles);
        $stockByProduct = self::getContainer()->get(StockRepository::class)->byProduct();
        foreach (self::getContainer()->get(ProductRepository::class)->articles() as $product) {
            $reported = array_find($articles, static fn (ReportedProduct $article): bool => $article->id->equals($product->id()));
            self::assertInstanceOf(ReportedProduct::class, $reported);
            self::assertSame(ProductStock::of($product, $stockByProduct[(string) $product->id()] ?? [], ProductStockSetting::DEFAULT_LOW_STOCK_THRESHOLD)->potential->toArray(ContributionRates::standard()), StockPotential::of($reported)->toArray(ContributionRates::standard()), $product->displayName());
        }

        $byName = [];
        foreach ($articles as $article) {
            $byName[$article->name] = $article->stock;
        }
        $values = static fn (string $name): array => array_map(static fn ($stock): array => [$stock->offered, $stock->onHand, $stock->remainingValue->amount()], $byName[$name]);
        self::assertEqualsCanonicalizing([[true, 2, 667], [true, 5, 500]], $values('Forêt'));
        self::assertSame([[true, -2, 0]], $values('Mousse'));
        self::assertSame([[true, 0, 0]], $values('Vide'));
        self::assertNull($byName['Vide'][0]->firstReceivedAt);
        self::assertSame([[false, 2, 1_000]], $values('Tote'));
        self::assertSame([1_500, 1_500], array_map(static fn ($stock): int => $stock->sellingPrice->amount(), $byName['Forêt']));
        self::assertSame([[true, 50_000, 50_000]], $values('Grand lot'));
        $several = array_values(array_filter($byName['Forêt'], static fn ($stock): bool => 5 === $stock->onHand));
        self::assertSame([[10, 5, 1_000]], array_map(static fn ($lot): array => [$lot->quantity, $lot->remaining, $lot->totalCost->amount()], $several[0]->lots));
        self::assertSame([], $byName['Mousse'][0]->lots);
        self::assertEquals(new \DateTimeImmutable('2026-05-01'), $several[0]->firstReceivedAt);
    }

    public function testEachStockIsPricedByItsFormat(): void
    {
        $category = Category::create($this->workspace, 'Affiche', 'AFF');
        $category->prefixNames(false);
        $category->defineVariants(['É5', 'A4']);
        $print = Product::create($this->workspace, 'AFF-1', 'Forêt', Money::cents(1_500), $category, TestMoment::get(), ['É5 · vert', 'A4 · vert']);
        $print->prices()->byFormat()->start(['É5' => 900]);
        $small = StockItem::open($print, 'É5 · vert');
        $small->receive(2, Money::cents(100), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $large = StockItem::open($print, 'A4 · vert');
        $large->receive(1, Money::cents(100), LotOrigin::Purchase, new \DateTimeImmutable('2026-07-01'));
        $this->persist($category, $print, $small, $large, new SellingPriceChange($print, Money::cents(700), TestMoment::get()));

        $stock = self::getContainer()->get(ReportedProducts::class)->articles()[0]->stock;

        self::assertSame(3_300, StockPotential::of(self::getContainer()->get(ReportedProducts::class)->articles()[0])->turnover->amount());
        self::assertEqualsCanonicalizing([900, 1_500], array_map(static fn ($item): int => $item->sellingPrice->amount(), $stock));
    }

    private function persist(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
    }
}
