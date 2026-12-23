<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Infrastructure;

use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Design\Application\DesignView;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\GetProduct\GetProductHandler;
use App\Product\Application\ListCategories\ListCategoriesHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Domain\CategoryRepository;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\AbortMigration;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DesignCategoryMigrationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private Connection $connection;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->connection = self::getContainer()->get(Connection::class);
    }

    public function testDesignsTakeTheCategoryOfTheirFormatAndCardColoursBecomeTheirVariants(): void
    {
        $card = $this->category('Carte', ['original', 'vert', 'rouge']);
        $print = $this->category('Print', ['15x15']);
        $cha = self::createProduct('Chat', 500, 0, ['vert', 'rouge'], $card);
        $rei = self::createProduct('Renne', 500, 0, ['original'], $card);
        $fox = self::createProduct('Renard', 700, 0, ['15x15'], $print);
        $designs = array_map(static fn (string $product): string => (string) self::getContainer()->get(DesignProductHandler::class)($product), [$cha, $rei, $fox]);

        $this->migrate('down');
        $this->migrate('up');
        self::getContainer()->get('doctrine')->getManager()->clear();

        [$chat, $renne, $renard] = array_map(static fn (string $id): DesignView => self::getContainer()->get(GetDesignHandler::class)($id), $designs);
        self::assertSame([['vert', 'rouge'], ['original'], []], [$chat->variants, $renne->variants, $renard->variants]);
        self::assertSame([500, [], 'validated'], [$chat->renditions[0]['sellingPrice'], $chat->renditions[0]['formats'], $chat->status]);
        self::assertSame([['name' => '15x15', 'price' => 700]], $renard->renditions[0]['formats']);

        $categories = array_column(self::getContainer()->get(ListCategoriesHandler::class)(), null, 'name');
        self::assertSame([[], ['15x15']], [$categories['Carte']->variants, $categories['Print']->variants]);

        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($cha, 'Chat', 500, ['vert', 'rouge'], $card));
        self::getContainer()->get('doctrine')->getManager()->clear();
        $product = self::getContainer()->get(GetProductHandler::class)($cha)->product;
        self::assertSame([500, ['vert', 'rouge'], [], ['vert', 'rouge']], [$product->sellingPrice, $product->variants, $product->formats, $product->designVariants]);
        self::assertSame([null], array_column($product->priceHistory, 'format'));
    }

    public function testItStopsBeforeAnyChangeWhenADesignHasTwoRenditionsInACategory(): void
    {
        $print = $this->category('Print', ['15x15']);
        self::getContainer()->get(DesignProductHandler::class)(self::createProduct('Renard', 700, 0, ['15x15'], $print));
        $this->migrate('down');
        $this->connection->executeStatement("INSERT INTO format (id, name, variants, adaptations, selling_price_cents, workspace_id, category_id) SELECT gen_random_uuid(), 'Autre', variants, adaptations, 0, workspace_id, category_id FROM format");
        $this->connection->executeStatement("INSERT INTO design_rendition (id, design_id, format_id, product_name, created_at, variants, adaptations, done_adaptations, selling_price_cents) SELECT gen_random_uuid(), x.design_id, f.id, 'Autre', x.created_at, x.variants, x.adaptations, x.done_adaptations, x.selling_price_cents FROM design_rendition x, format f WHERE f.name = 'Autre'");

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('The design "Renard" has two renditions in one category');

        $this->migrate('up');
    }

    /**
     * @param list<string> $formats
     */
    private function category(string $name, array $formats): string
    {
        $category = self::getContainer()->get(CreateCategoryHandler::class)($name);
        $category->defineVariants($formats);
        self::getContainer()->get(CategoryRepository::class)->add($category);
        self::getContainer()->get('doctrine')->getManager()->flush();

        return (string) $category->id();
    }

    private function migrate(string $direction): void
    {
        $file = __DIR__.'/../../../../migrations/Version20261223150000.php';
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);
        'up' === $direction ? $migration->up(new Schema()) : $migration->down(new Schema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }
    }
}
