<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Infrastructure;

use App\Design\Application\CreateFormat\CreateFormat;
use App\Design\Application\CreateFormat\CreateFormatHandler;
use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\DiscountRuleDefinition;
use App\Discount\Application\ListDiscountRules\ListDiscountRulesHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\PreviewOrder\PreviewOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DiscountRules;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\AbortMigration;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class FormatLabelsMigrationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private Connection $connection;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->connection = self::getContainer()->get(Connection::class);
    }

    public function testTheLabelBecomesTheFormatAndTheFiguresStay(): void
    {
        $print = $this->category('Print', ['15x15', '8x8']);
        $sticker = $this->category('Sticker', ['mat', 'frosted']);
        $carte = $this->category('Carte', ['original', 'vert', 'rouge']);
        $squares = $this->format('Tirages carrés', $print, ['15x15', '8x8']);
        $stickers = $this->format('Stickers', $sticker, ['mat', 'holo']);
        $card = $this->format('Carte', $carte, []);
        $renard = self::createProduct('Renard', 500, variants: ['15x15'], categoryId: $print);
        $mousse = self::createProduct('Mousse', 300, variants: ['frosted'], categoryId: $sticker);
        $chat = self::createProduct('Chat', 500, variants: ['vert', 'rouge'], categoryId: $carte);
        $rei = self::createProduct('Rei', 500, variants: ['original'], categoryId: $carte);
        foreach ([[$renard, $squares], [$chat, $card], [$rei, $card]] as [$product, $format]) {
            self::getContainer()->get(DesignProductHandler::class)($product, $format, null);
        }
        self::getContainer()->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition('−1 € sur les 15x15', [DiscountRules::category($print, 1, '15x15')], 'amountOff', 100));
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $order = (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(
            new \DateTimeImmutable('2030-03-14 12:00'),
            [new RequestedLine($renard, '15x15', 2), new RequestedLine($mousse, 'frosted', 1), new RequestedLine($chat, 'vert', 1), new RequestedLine($rei, 'original', 1)],
        ))->id();
        $before = $this->figures();
        $this->rewindSchema([$squares => ['15x15', '8x8'], $stickers => ['mat', 'holo']]);

        $this->migrate();

        self::assertSame($before, $this->figures());
        self::assertSame(
            ['Carte' => 'Carte', 'Chat' => 'Carte', 'Mousse' => 'frosted', 'Renard' => '15x15'],
            ['Carte' => $this->formatOf($rei), 'Chat' => $this->formatOf($chat), 'Mousse' => $this->formatOf($mousse), 'Renard' => $this->formatOf($renard)],
        );
        self::assertSame(['15x15', '8x8', 'Carte', 'frosted', 'holo', 'mat'], $this->column('SELECT name FROM format ORDER BY name COLLATE "C"'));
        self::assertSame(
            ['["vert", "rouge"]|', '[]|15x15', '[]|frosted', '[]|original'],
            $this->column('SELECT CAST(CAST(variants AS jsonb) AS text) || \'|\' || COALESCE(former_variant, \'\') FROM product ORDER BY 1'),
        );
        self::assertSame(['[]', '[]', '["vert", "rouge"]'], $this->column('SELECT CAST(CAST(variants AS jsonb) AS text) FROM category ORDER BY jsonb_array_length(CAST(variants AS jsonb)), 1'));
        self::assertSame(['["vert", "rouge"]'], $this->column('SELECT CAST(CAST(d.variants AS jsonb) AS text) FROM design d JOIN design_rendition r ON r.design_id = d.id WHERE r.product_id = ?', [Ulid::fromString($chat)->toRfc4122()]));
        self::assertSame(['vert'], $this->column('SELECT variant FROM order_line WHERE variant IS NOT NULL'));
        self::assertSame(['vert'], $this->column('SELECT variant FROM stock_item WHERE variant IS NOT NULL'));
        self::assertSame(['vert'], $this->column('SELECT e #>> \'{item,variant}\' FROM order_line, jsonb_array_elements(takings) AS e WHERE e #>> \'{item,variant}\' IS NOT NULL'));
        self::assertSame([], $this->column('SELECT c->>\'variant\' FROM "order", jsonb_array_elements(applied_discounts) AS d, jsonb_array_elements(d -> \'covers\') AS c WHERE c->>\'variant\' IS NOT NULL'));

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertSame(['Print · 15x15'], DiscountRules::names(self::getContainer()->get(ListDiscountRulesHandler::class)()[0]));
        self::assertCount(4, self::getContainer()->get(GetOrderHandler::class)($order)->lines);
        $preview = self::getContainer()->get(PreviewOrderHandler::class)(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($renard, null, 2), new RequestedLine($rei, null, 1)]);
        self::assertSame([['label' => '−1 € sur les 15x15 ×2', 'amount' => 200]], array_map(static fn (array $discount): array => ['label' => $discount['label'], 'amount' => $discount['amount']], $preview->discounts));
    }

    public function testAProductHoldingTwoFormatsStopsTheMigration(): void
    {
        $print = $this->category('Print', ['A3', 'A4']);
        self::createProduct('Forêt', 1_500, variants: ['A3', 'A4'], categoryId: $print, reference: 'PRI-FORET');
        $this->rewindSchema([]);

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('PRI-FORET');

        $this->migrate();
    }

    public function testAProductMixingAFormatWithAColourOfItsHistoryStopsTheMigration(): void
    {
        $carte = $this->category('Carte', ['vert']);
        $chat = self::createProduct('Chat', 500, variants: ['vert'], categoryId: $carte, reference: 'CAR-CHA');
        $this->connection->executeStatement('UPDATE product SET variants = \'["mat"]\' WHERE id = ?', [Ulid::fromString($chat)->toRfc4122()]);
        $this->connection->executeStatement('INSERT INTO stock_item (id, workspace_id, product_id, variant, on_hand) SELECT ?, workspace_id, id, \'vert\', 1 FROM product', [(new Ulid())->toRfc4122()]);
        $this->rewindSchema([]);

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('CAR-CHA');

        $this->migrate();
    }

    /**
     * @param list<string> $variants
     */
    private function category(string $name, array $variants): string
    {
        return (string) self::getContainer()->get(CreateCategoryHandler::class)($name, variants: $variants)->id();
    }

    /**
     * @param list<string> $variants
     */
    private function format(string $name, string $category, array $variants): string
    {
        return (string) self::getContainer()->get(CreateFormatHandler::class)(new CreateFormat($name, $category, 500))->id();
    }

    /**
     * @param array<string, list<string>> $formatVariants
     */
    private function rewindSchema(array $formatVariants): void
    {
        $this->connection->executeStatement('ALTER TABLE format ADD variants JSON DEFAULT \'[]\' NOT NULL');
        $this->connection->executeStatement('ALTER TABLE design_rendition ADD variants JSON DEFAULT \'[]\' NOT NULL');
        $this->connection->executeStatement('ALTER TABLE product DROP former_variant');
        $this->connection->executeStatement('ALTER TABLE discount_condition_target DROP format_id');
        $this->connection->executeStatement('UPDATE design SET variants = \'[]\'');
        foreach ($formatVariants as $format => $variants) {
            $this->connection->executeStatement('UPDATE format SET variants = ? WHERE id = ?', [json_encode($variants), Ulid::fromString($format)->toRfc4122()]);
        }
    }

    private function migrate(): void
    {
        $file = __DIR__.'/../../../../migrations/Version20261223120000.php';
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $parameters = [];
            foreach ($query->getParameters() as $name => $value) {
                $parameters[(string) $name] = $value;
            }
            $types = [];
            foreach ($query->getTypes() as $name => $type) {
                self::assertInstanceOf(ArrayParameterType::class, $type);
                $types[(string) $name] = $type;
            }
            $this->connection->executeStatement($query->getStatement(), $parameters, $types);
        }
    }

    /**
     * @return list<list<string>>
     */
    private function figures(): array
    {
        return [
            $this->column('SELECT CAST(SUM(on_hand) AS text) FROM stock_item'),
            $this->column('SELECT CAST(total_cents AS text) FROM "order" ORDER BY id'),
            $this->column('SELECT CAST(SUM(quantity) AS text) FROM order_line'),
        ];
    }

    private function formatOf(string $product): string
    {
        return $this->column('SELECT f.name FROM format f JOIN design_rendition r ON r.format_id = f.id WHERE r.product_id = ?', [Ulid::fromString($product)->toRfc4122()])[0] ?? '';
    }

    /**
     * @param list<string> $parameters
     *
     * @return list<string>
     */
    private function column(string $sql, array $parameters = []): array
    {
        return array_map(static fn (mixed $value): string => \is_scalar($value) ? (string) $value : '', $this->connection->fetchFirstColumn($sql, $parameters));
    }
}
