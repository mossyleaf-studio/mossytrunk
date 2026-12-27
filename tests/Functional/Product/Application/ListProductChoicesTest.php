<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Product\Application\ArchiveProduct\ArchiveProductHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\ListProductChoices\ListProductChoicesHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\SetChannelPrice\SetChannelPriceHandler;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\Json;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class ListProductChoicesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private const array FIELDS = ['activeVariants', 'archived', 'categoryId', 'categoryName', 'channelPrices', 'collectionId', 'collectionName', 'displayName', 'formats', 'id', 'kind', 'priceHistory', 'reference', 'sellingPrice', 'variants'];

    public function testAWorkspaceWithoutProductsHasNoChoice(): void
    {
        self::actAsMemberOf();

        self::assertSame([], self::getContainer()->get(ListProductChoicesHandler::class)());
    }

    public function testEveryFieldOfAChoiceIsTheOneOfTheFullList(): void
    {
        self::actAsMemberOf();
        $this->arrangeCatalogue();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $choices = self::decoded(self::getContainer()->get(ListProductChoicesHandler::class)());
        $full = array_map(static fn (array $product): array => array_intersect_key($product, array_flip(self::FIELDS)), self::decoded(self::getContainer()->get(ListProductsHandler::class)()));

        self::assertSame(self::sorted($full), self::sorted($choices));
        self::assertSame(['P-OLD', 'P-PLAIN', 'P-PRINT', 'P-SHIFT', 'P-GONE', 'P-STICKER', 'P-SUPPLY'], array_column($choices, 'reference'));
        self::assertSame(['Ancien Vieille', 'Lichen', 'Print Forêt', 'Print Herbier', 'Sticker Fanée', 'Sticker Mousse', 'Sticker Pochette'], array_column($choices, 'displayName'));
        $print = $choices[2];
        self::assertSame(['A4 · Mat', 'A3 · Mat', 'A5 · Mat'], $print['activeVariants']);
        self::assertSame(['A4' => 1_900, 'A3' => 2_400, 'A5' => 1_900], array_column(Json::objects($print, 'formats'), 'price', 'name'));
        self::assertContains('2026-04-01', array_column(Json::objects($print, 'priceHistory'), 'sinceDay'));
        self::assertSame('Forêt de mousse', $choices[5]['collectionName']);
        self::assertSame(['A4' => 700, 'Écu' => 800], array_column(Json::objects($choices[3], 'formats'), 'price', 'name'));
        self::assertSame([850], array_values(Json::array($choices[3], 'formats', 1, 'channelPrices')));
    }

    private function arrangeCatalogue(): void
    {
        $categories = self::getContainer()->get(CreateCategoryHandler::class);
        $print = (string) $categories('Print', variants: ['A4', 'A3', 'A5', 'A2', 'Écu'])->id();
        $sticker = (string) $categories('Sticker')->id();
        $plain = (string) $categories('Carte', prefixesNames: false)->id();
        $old = (string) $categories('Ancien')->id();

        $create = self::getContainer()->get(CreateProductHandler::class);
        $forest = (string) $create(new CreateProduct('Forêt', 1_900, ['A4 · Mat', 'A4 · Brillant', 'A3 · Mat', 'A2 · Mat'], $print, reference: 'P-PRINT', formatPrices: ['A3' => 2_400]));
        $moss = self::createProduct('Mousse', 400, categoryId: $sticker, reference: 'P-STICKER');
        self::createProduct('Lichen', 250, categoryId: $plain, reference: 'P-PLAIN');
        $herbarium = self::createProduct('Herbier', 300, categoryId: $plain, reference: 'P-SHIFT');
        $gone = self::createProduct('Fanée', 100, categoryId: $sticker, reference: 'P-GONE');
        $oldProduct = self::createProduct('Vieille', 100, categoryId: $old, reference: 'P-OLD');
        $create(new CreateProduct('Pochette', 0, ['Kraft'], $sticker, reference: 'P-SUPPLY', kind: ProductKind::Supply));

        $channel = (string) self::getContainer()->get(CreateChannelHandler::class)('Boutique', ChannelKind::Online, 'website');
        $price = self::getContainer()->get(SetChannelPriceHandler::class);
        $price($forest, $channel, 2_000, 'A4');
        $price($moss, $channel, 450);

        self::getContainer()->get(ArchiveProductHandler::class)($gone);
        self::getContainer()->get(DesignProductHandler::class)($moss, (string) self::getContainer()->get(CreateCollectionHandler::class)('Forêt de mousse', null));

        $products = self::getContainer()->get(ProductRepository::class);
        $entity = $products->get(Ulid::fromString($forest));
        $entity->category()->archiveVariants(['A2']);
        $entity->archiveVariant('Brillant', true);
        $entity->removeVariant('A2 · Mat');
        $entity->addVariant('A5 · Mat');
        $reclassified = $products->get(Ulid::fromString($herbarium));
        $reclassified->classify($entity->category());
        $reclassified->addVariant('A4');
        $reclassified->addVariant('Écu');
        $reclassified->prices()->record(Money::cents(700), new \DateTimeImmutable(), new \DateTimeImmutable('2100-01-01'), 'A4');
        $reclassified->prices()->record(Money::cents(800), new \DateTimeImmutable(), new \DateTimeImmutable('2100-01-01'), 'Écu');
        $entity->prices()->record(Money::cents(2_500), new \DateTimeImmutable('2026-03-31 22:30 UTC'), new \DateTimeImmutable('2100-01-01'), 'A3');
        $entity->prices()->record(Money::cents(2_300), new \DateTimeImmutable('2025-01-01 12:00 UTC'), new \DateTimeImmutable('2100-01-01'), 'A3');
        $products->get(Ulid::fromString($oldProduct))->category()->archive(new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $price($herbarium, $channel, 850, 'Écu');
    }

    /**
     * @param list<object> $views
     *
     * @return list<array<mixed>>
     */
    private static function decoded(array $views): array
    {
        return array_map(static fn (object $view): array => Json::decode(json_encode($view, \JSON_THROW_ON_ERROR)), $views);
    }

    /**
     * @param list<array<mixed>> $products
     *
     * @return list<array<mixed>>
     */
    private static function sorted(array $products): array
    {
        return array_map(static function (array $product): array {
            $channelPrices = Json::array($product, 'channelPrices');
            ksort($channelPrices);
            $product['channelPrices'] = $channelPrices;
            ksort($product);

            return $product;
        }, $products);
    }
}
