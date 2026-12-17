<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Infrastructure\Persistence;

use App\Order\Domain\Basket;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\ProductRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class MissingCostsOfTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    public function testOnlyOrdersWithAnUncostedLineOfTheProductAreReturnedWithAllTheirLines(): void
    {
        self::actAsMemberOf();
        $workspace = self::getContainer()->get(WorkspaceContext::class)->current();
        $products = self::getContainer()->get(ProductRepository::class);
        $sticker = Ulid::fromString(self::createProduct('Mousse', 400));
        $badge = Ulid::fromString(self::createProduct('Badge', 500));
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $stickerItem = $products->get($sticker)->sellable(null);
        $badgeItem = $products->get($badge)->sellable(null);
        $orders = [
            'uncosted' => Order::placeOn('CMD-1', self::mainChannel(), $workspace, BusinessTime::at('2026-05-01 10:00'), new Basket([new OrderedItem($stickerItem, 1), (new OrderedItem($badgeItem, 2))->costing(Money::cents(100))]), []),
            'costed' => Order::placeOn('CMD-2', self::mainChannel(), $workspace, BusinessTime::at('2026-05-01 11:00'), new Basket([(new OrderedItem($stickerItem, 1))->costing(Money::cents(50))]), []),
            'other product' => Order::placeOn('CMD-3', self::mainChannel(), $workspace, BusinessTime::at('2026-05-01 12:00'), new Basket([new OrderedItem($badgeItem, 1)]), []),
        ];
        foreach ($orders as $order) {
            $entityManager->persist($order);
        }
        $entityManager->flush();
        $entityManager->clear();

        $found = self::getContainer()->get(OrderRepository::class)->missingCostsOf([$sticker]);

        self::assertSame(['CMD-1'], array_map(static fn (Order $order): string => $order->reference(), $found));
        self::assertCount(2, $found[0]->lines());
    }

    public function testOrdersMissingACostOfSeveralProductsAreReturnedOnce(): void
    {
        self::actAsMemberOf();
        $workspace = self::getContainer()->get(WorkspaceContext::class)->current();
        $products = self::getContainer()->get(ProductRepository::class);
        $sticker = Ulid::fromString(self::createProduct('Mousse', 400));
        $badge = Ulid::fromString(self::createProduct('Badge', 500));
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $stickerItem = $products->get($sticker)->sellable(null);
        $badgeItem = $products->get($badge)->sellable(null);
        $both = Order::placeOn('CMD-1', self::mainChannel(), $workspace, BusinessTime::at('2026-05-01 10:00'), new Basket([new OrderedItem($stickerItem, 1), new OrderedItem($badgeItem, 1)]), []);
        $badgeOnly = Order::placeOn('CMD-2', self::mainChannel(), $workspace, BusinessTime::at('2026-05-01 11:00'), new Basket([new OrderedItem($badgeItem, 1)]), []);
        $costed = Order::placeOn('CMD-3', self::mainChannel(), $workspace, BusinessTime::at('2026-05-01 12:00'), new Basket([(new OrderedItem($stickerItem, 1))->costing(Money::cents(50))]), []);
        foreach ([$both, $badgeOnly, $costed] as $order) {
            $entityManager->persist($order);
        }
        $entityManager->flush();
        $entityManager->clear();

        $found = self::getContainer()->get(OrderRepository::class)->missingCostsOf([$sticker, $badge]);

        $references = array_map(static fn (Order $order): string => $order->reference(), $found);
        sort($references);
        self::assertSame(['CMD-1', 'CMD-2'], $references);
    }

    private static function mainChannel(): Ulid
    {
        return self::getContainer()->get(SalesChannelRepository::class)->main()->id();
    }
}
