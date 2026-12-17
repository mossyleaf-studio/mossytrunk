<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Persistence;

use App\Integration\Application\ArticleNames;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Domain\ProductKind;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class DbalArticleNamesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    public function testNamesOnlyTheRequestedArticlesWithTheirTypePrefix(): void
    {
        self::actAsMemberOf();
        $types = self::getContainer()->get(CreateProductTypeHandler::class);
        $sticker = self::createProduct('Mousse', 400, typeId: (string) $types('Sticker')->id());
        $plain = self::createProduct('Lichen', 250, typeId: (string) $types('Carte', prefixesNames: false)->id());
        $other = self::createProduct('Fougère', 300);
        $supply = self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, kind: ProductKind::Supply));

        $names = self::getContainer()->get(ArticleNames::class)->of([Ulid::fromString($sticker), Ulid::fromString($plain), $supply, new Ulid()]);

        self::assertEquals([$sticker => 'Sticker Mousse', $plain => 'Lichen'], $names);
        self::assertNotContains($other, array_keys($names));
        self::assertSame([], self::getContainer()->get(ArticleNames::class)->of([]));
    }
}
