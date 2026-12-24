<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Product\Application\CreateCategory\CategoryCreator;
use App\Product\Application\FittedVariant;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\Money;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\ImportsSumUpSales;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class ImportLongVariantNamesTest extends KernelTestCase
{
    use ImportsSumUpSales;

    public function testALongVariantNameIsShortenedAndBlocksNoOtherSale(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $long = str_repeat('é', 300);
        $this->willSell(['TX-PIN' => ['Pin', null], 'TX-LONG' => ['Print', $long]]);

        self::assertSame(2, $this->import()->ordersImported);
        $variants = $this->variantsOf('Print');
        self::assertCount(1, $variants);
        self::assertSame(100, mb_strlen($variants[0]));
        $order = self::getContainer()->get(GetOrderHandler::class)(self::ordersBySale()['TX-LONG']->id);
        self::assertSame('Print — '.$variants[0], $order->lines[0]['label']);

        $this->willSell(['TX-PIN' => ['Pin', null], 'TX-LONG' => ['Print', $long], 'TX-AGAIN' => ['Print', $long]]);

        self::assertSame(1, $this->import()->ordersImported);
        self::assertSame($variants, $this->variantsOf('Print'));
        self::assertCount(2, self::getContainer()->get(ListProductsHandler::class)());
    }

    public function testLongNamesDifferingAfterTheCutStayApartAndEachPartIsLimitedOnItsOwn(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $cards = self::getContainer()->get(CategoryCreator::class)->create('Cards', variants: ['A4']);
        self::createProduct('Card', 600, 0, ['A4'], (string) $cards->id());
        $long = str_repeat('a', 150);
        $this->willSell(['TX-1' => ['Print', $long.'1'], 'TX-2' => ['Print', $long.'2'], 'TX-3' => ['Card', 'a4 · '.$long], 'TX-4' => ['Card', 'Nope · '.$long]]);

        self::assertSame(4, $this->import()->ordersImported);
        self::assertCount(2, array_unique($this->variantsOf('Print')));
        $card = $this->variantsOf('Card');
        self::assertContains('A4 · '.self::shortened($card, 'A4 · '), $card);
        foreach ($card as $variant) {
            self::assertLessThanOrEqual(107, mb_strlen($variant));
        }
        self::assertCount(1, array_filter($card, static fn (string $variant): bool => str_starts_with($variant, 'Nope - ') && 100 === mb_strlen($variant)));
    }

    public function testAKnownLongFormatAndALongVariantTooLongTogetherAreShortenedAsOneName(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $format = str_repeat('f', 200);
        $cards = self::getContainer()->get(CategoryCreator::class)->create('Cards', variants: ['A4']);
        self::createProduct('Card', 600, 0, ['A4'], (string) $cards->id());
        self::getContainer()->get(CategoryRepository::class)->get($cards->id())->defineVariants(['A4', $format]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->willSell(['TX-LONG' => ['Card', $format.' · '.str_repeat('z', 150)], 'TX-PIN' => ['Pin', null]]);

        self::assertSame(2, $this->import()->ordersImported);
        foreach ($this->variantsOf('Card') as $variant) {
            self::assertLessThanOrEqual(100, mb_strlen($variant));
        }
    }

    public function testALongVariantAlreadyHeldIsMatched(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $held = str_repeat('b', 200);
        $print = self::createProduct('Print', 600, 0, ['A4']);
        self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($print))->replaceVariants([FittedVariant::of($held, []), $held]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->willSell(['TX-HELD' => ['Print', $held]]);

        $this->import();

        self::assertCount(2, $this->variantsOf('Print'));
        $order = self::getContainer()->get(GetOrderHandler::class)(self::ordersBySale()['TX-HELD']->id);
        self::assertSame('Print — '.$held, $order->lines[0]['label']);
    }

    /**
     * @param array<string, array{string, ?string}> $sales
     */
    private function willSell(array $sales): void
    {
        $fetched = [];
        foreach ($sales as $reference => [$name, $variant]) {
            $fetched[] = ExternalSales::sumUp($reference, new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(700), [ExternalSales::line($name, Money::cents(700), 1, variant: $variant)]);
        }
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn($fetched);
    }

    /**
     * @return list<string>
     */
    private function variantsOf(string $name): array
    {
        foreach (self::getContainer()->get(ListProductsHandler::class)() as $product) {
            if ($product->name === $name) {
                return $product->variants;
            }
        }

        return [];
    }

    /**
     * @param list<string> $variants
     */
    private static function shortened(array $variants, string $prefix): string
    {
        $found = array_find($variants, static fn (string $variant): bool => str_starts_with($variant, $prefix) && mb_strlen($prefix) + 100 === mb_strlen($variant));
        self::assertNotNull($found);

        return mb_substr($found, mb_strlen($prefix));
    }
}
