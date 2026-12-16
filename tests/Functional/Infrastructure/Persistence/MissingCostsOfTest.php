<?php

declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Persistence;

use App\Application\WorkspaceContext;
use App\Domain\Order\Basket;
use App\Domain\Order\NoChannelCharges;
use App\Domain\Order\Order;
use App\Domain\Order\OrderedItem;
use App\Domain\Order\OrderRepository;
use App\Domain\Product\ProductRepository;
use App\Domain\Sales\SalesChannelRepository;
use App\Domain\Shared\BusinessTime;
use App\Domain\Shared\Money;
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
            'uncosted' => Order::placeOn('CMD-1', self::mainChannel(), $workspace, BusinessTime::at('2026-05-01 10:00'), new Basket([(new OrderedItem($stickerItem, 1))->costing(Money::zero()), (new OrderedItem($badgeItem, 2))->costing(Money::cents(100))]), new NoChannelCharges()),
            'costed' => Order::placeOn('CMD-2', self::mainChannel(), $workspace, BusinessTime::at('2026-05-01 11:00'), new Basket([(new OrderedItem($stickerItem, 1))->costing(Money::cents(50))]), new NoChannelCharges()),
            'other product' => Order::placeOn('CMD-3', self::mainChannel(), $workspace, BusinessTime::at('2026-05-01 12:00'), new Basket([(new OrderedItem($badgeItem, 1))->costing(Money::zero())]), new NoChannelCharges()),
        ];
        foreach ($orders as $order) {
            $entityManager->persist($order);
        }
        $entityManager->flush();
        $entityManager->clear();

        $found = self::getContainer()->get(OrderRepository::class)->missingCostsOf($sticker);

        self::assertSame(['CMD-1'], array_map(static fn (Order $order): string => $order->reference(), $found));
        self::assertCount(2, $found[0]->lines());
    }

    private static function mainChannel(): Ulid
    {
        return self::getContainer()->get(SalesChannelRepository::class)->main()->id();
    }
}
