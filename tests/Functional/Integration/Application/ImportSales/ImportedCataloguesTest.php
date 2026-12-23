<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application\ImportSales;

use App\Integration\Application\ImportSales\ImportedCatalogues;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class ImportedCataloguesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testEachCatalogueIsIndependentOfTheOthers(): void
    {
        $catalogues = self::getContainer()->get(ImportedCatalogues::class);
        $first = $catalogues->create();
        $second = $catalogues->create();

        $first->growth->createFor('Aimant', null, Money::cents(500));

        self::assertSame([1, 0], [$first->growth->createdCount(), $second->growth->createdCount()]);
        self::assertNotSame($first->index, $second->index);
    }

    public function testTheIndexFindsAProductByNameOrByCategoryPrefixedName(): void
    {
        $badge = self::createProduct('Badge', 300, reference: 'BDG');
        $index = self::getContainer()->get(ImportedCatalogues::class)->create()->index;

        self::assertSame($badge, (string) $index->find('Badge', null)?->id());
        self::assertSame($badge, (string) $index->find('badge', 'Pins')?->id());
        self::assertSame($badge, (string) $index->withReference('BDG')?->id());
        self::assertNull($index->find('Inconnu', 'Pins'));
        self::assertSame($badge, (string) $index->withId(new Ulid($badge))?->id());
    }

    public function testGrowthRegistersWhatItCreatesInTheIndexAndCountsCategories(): void
    {
        $catalogue = self::getContainer()->get(ImportedCatalogues::class)->create();

        $created = $catalogue->growth->createFor('Pins Lune', 'Pins', Money::cents(400));

        self::assertSame($created, $catalogue->index->find('Pins Lune', 'Pins'));
        self::assertSame($created, $catalogue->index->find('Lune', 'Pins'));
        self::assertTrue($catalogue->growth->wasCreated($created));
        self::assertSame([1, 1], [$catalogue->growth->createdCount(), $catalogue->growth->categoriesCreatedCount()]);

        $catalogue->growth->createFor('Pins Soleil', 'pins', Money::cents(400));
        self::assertSame([2, 1], [$catalogue->growth->createdCount(), $catalogue->growth->categoriesCreatedCount()]);
    }
}
