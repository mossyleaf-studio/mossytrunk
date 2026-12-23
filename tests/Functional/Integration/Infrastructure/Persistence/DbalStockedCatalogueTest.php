<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Persistence;

use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\CreateFormat\CreateFormat;
use App\Design\Application\CreateFormat\CreateFormatHandler;
use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Design\Domain\DesignCollectionRepository;
use App\Identity\Domain\User;
use App\Integration\Application\StockedCatalogue;
use App\Product\Application\ArchiveProduct\ArchiveProductHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\SetChannelPrice\SetChannelPriceHandler;
use App\Product\Domain\Product;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\Sku;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\VariantLabel;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockRepository;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class DbalStockedCatalogueTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private User $member;
    private Ulid $channel;

    protected function setUp(): void
    {
        $this->member = self::actAsMemberOf();
        $categories = self::getContainer()->get(CreateCategoryHandler::class);
        $printCategory = (string) $categories('Print', variants: ['A4', 'A3', 'A2'])->id();
        $stickerCategory = (string) $categories('Sticker')->id();
        $plainCategory = (string) $categories('Carte', prefixesNames: false)->id();
        $archivedCategory = (string) $categories('Ancien')->id();

        $print = self::createProduct('Forêt', 1_800, variants: ['A4', 'A3', 'A2'], categoryId: $printCategory, reference: 'P-PRINT');
        $sticker = self::createProduct('Mousse', 400, categoryId: $stickerCategory, reference: 'P-STICKER');
        $plain = self::createProduct('Lichen', 250, categoryId: $plainCategory, reference: 'P-PLAIN');
        $gone = self::createProduct('Fanée', 100, categoryId: $stickerCategory, reference: 'P-GONE');
        $oldCategoryProduct = self::createProduct('Vieille', 100, categoryId: $archivedCategory, reference: 'P-OLD');
        self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, kind: ProductKind::Supply));

        $this->channel = self::getContainer()->get(CreateChannelHandler::class)('Boutique', ChannelKind::Online, 'website');
        foreach (['A4' => 2_000, 'A3' => 2_100] as $format => $price) {
            self::getContainer()->get(SetChannelPriceHandler::class)($print, (string) $this->channel, $price, $format);
        }
        self::getContainer()->get(ArchiveProductHandler::class)($gone);

        self::restock($print, 'A3', 4);
        self::restock($print, 'A4', 7);
        self::restock($sticker, null, 12);

        $products = self::getContainer()->get(ProductRepository::class);
        $products->get(Ulid::fromString($print))->category()->archiveVariants(['A2']);
        $products->get(Ulid::fromString($oldCategoryProduct))->category()->archive(new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $format = (string) self::getContainer()->get(CreateFormatHandler::class)(new CreateFormat('Sticker 5 cm', $stickerCategory, 400, [], []))->id();
        self::getContainer()->get(DesignProductHandler::class)($sticker, $format, (string) self::getContainer()->get(CreateCollectionHandler::class)('Forêt de mousse', null));
    }

    public function testTheMainChannelSeesTheSameCatalogueAsTheEntities(): void
    {
        self::assertSame($this->expected(null), $this->fromSql(null));
        self::assertSame(['P-PLAIN', 'P-PRINT', 'P-STICKER'], array_column($this->fromSql(null), 1));
    }

    public function testAChannelOverridesThePriceOfTheProductsThatHaveOne(): void
    {
        self::assertSame($this->expected($this->channel), $this->fromSql($this->channel));
        self::assertSame(['P-PLAIN' => 250, 'P-PRINT' => 2_000, 'P-STICKER' => 400], array_column($this->fromSql($this->channel), 5, 1));
        self::assertSame(['P-PLAIN' => 250, 'P-PRINT' => 1_800, 'P-STICKER' => 400], array_column($this->fromSql(null), 5, 1));
    }

    public function testAnotherWorkspaceSeesOnlyItsOwnCatalogue(): void
    {
        self::actAsMemberOf('Autre atelier');
        $category = (string) self::getContainer()->get(CreateCategoryHandler::class)('Sticker')->id();
        self::createProduct('Ailleurs', 400, categoryId: $category, reference: 'P-ELSEWHERE');

        self::assertSame(['P-ELSEWHERE'], array_column($this->fromSql(null), 1));
        self::actAs($this->member);
        self::assertNotContains('P-ELSEWHERE', array_column($this->fromSql(null), 1));
    }

    public function testTwoCategoriesWithCloseNamesAreSentWithTheirOwnIds(): void
    {
        $categories = self::getContainer()->get(CreateCategoryHandler::class);
        $one = (string) $categories('Badge')->id();
        $many = (string) $categories('Badges')->id();
        self::createProduct('Seul', 100, categoryId: $one, reference: 'P-ONE');
        self::createProduct('Lot', 100, categoryId: $many, reference: 'P-MANY');

        $categories = array_column($this->fromSql(null), 3, 1);

        self::assertSame([[$one, 'Badge'], [$many, 'Badges']], [$categories['P-ONE'], $categories['P-MANY']]);
    }

    private static function restock(string $productId, ?string $variant, int $quantity): void
    {
        self::getContainer()->get(RestockHandler::class)(new Restock($productId, $variant, $quantity, $quantity * 100));
    }

    /**
     * @return list<array{string, string, string, array{string, string}, string, int, list<array{?string, string, int, int}>, ?array{string, string}}>
     */
    private function fromSql(?Ulid $channel): array
    {
        return array_map(
            static fn ($product): array => [
                $product->id,
                $product->reference,
                $product->name,
                [$product->category->id, $product->category->name],
                $product->displayName,
                $product->price->amount(),
                array_map(static fn ($item): array => [$item->variant, $item->sku, $item->available, $item->price->amount()], $product->items),
                null === $product->collection ? null : [$product->collection->id, $product->collection->name],
            ],
            self::getContainer()->get(StockedCatalogue::class)->pricedOn($channel),
        );
    }

    /**
     * @return list<array{string, string, string, array{string, string}, string, int, list<array{?string, string, int, int}>, ?array{string, string}}>
     */
    private function expected(?Ulid $channel): array
    {
        $stock = self::getContainer()->get(StockRepository::class)->byProduct();
        $collections = self::getContainer()->get(DesignCollectionRepository::class)->byProduct();
        $expected = [];
        foreach (self::getContainer()->get(ProductRepository::class)->articles() as $product) {
            $items = $product->isArchived() ? [] : self::itemsOf($product, $stock[(string) $product->id()] ?? [], $channel);
            $collection = $collections[(string) $product->id()] ?? null;
            if ([] !== $items) {
                $expected[] = [(string) $product->id(), $product->reference(), $product->name(), [(string) $product->category()->id(), $product->category()->name()], $product->displayName(), min(array_column($items, 3)), $items, null === $collection ? null : [(string) $collection->id(), $collection->name()]];
            }
        }

        return $expected;
    }

    /**
     * @param list<StockItem> $stock
     *
     * @return list<array{?string, string, int, int}>
     */
    private static function itemsOf(Product $product, array $stock, ?Ulid $channel): array
    {
        return array_map(
            static fn (?string $variant): array => [$variant, Sku::of($product->reference(), $variant), max(0, array_find($stock, static fn (StockItem $item): bool => VariantLabel::same($item->variant(), $variant))?->onHand() ?? 0), $product->prices()->on($channel, formatOrVariant: $variant)->amount()],
            $product->hasVariants() ? $product->activeVariants() : [null],
        );
    }
}
