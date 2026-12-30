<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Overlap;

use App\Discount\Application\ConditionDefinition;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Discount\Application\DiscountRuleDefinition;
use App\Discount\Application\TargetDefinition;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ConfigureConnection\ConnectionSettings;
use App\Integration\Application\ExternalLine;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\ReceiveSupplierOrder\ReceiveSupplierOrderHandler;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Identity\Domain\Email;
use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Order\Domain\Order;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\ProductKind;
use App\Purchasing\Domain\SupplierOrderRepository;
use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\Money;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Identity\Infrastructure\Security\SecurityUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Uid\Ulid;

final class Shop
{
    private const string PLACED_AT = '2026-07-10 15:00';

    private string $mousse;
    private string $neverStocked;
    private string $sleeve;
    private string $target;
    private string $event;
    private string $quietEvent;
    private string $discount;
    private string $supplier;
    private string $firstOrder;
    private string $secondOrder;
    private string $suppliedOrder;
    private string $supplyLine;
    private string $unknownOrder;
    private string $unknownLine;
    private string $orderedParcel;
    private string $parcelLine;
    private string $receivedParcel;
    private string $otherReceivedParcel;

    public static function open(Request $request): self
    {
        $shop = new self();
        $c = $request->services();
        $em = $c->get(EntityManagerInterface::class);
        $workspace = Workspace::create('Atelier', new \DateTimeImmutable('2026-06-01 10:00'));
        $user = User::join('account', Email::of('louis@mossytrunk.test'), $workspace, new \DateTimeImmutable('2026-06-01 10:00'));
        $em->persist($workspace);
        $em->persist($user);
        $em->persist(SalesChannel::main($workspace, 'Marchés', new \DateTimeImmutable('2026-06-01 10:00')));
        $em->flush();
        $request->user = SecurityUser::fromUser($user);
        $request->fresh();
        $c = $request->services();
        $request->connection()->beginTransaction();

        $create = $c->get(CreateProductHandler::class);
        $shop->mousse = (string) $create(new CreateProduct('Mousse', 400, reference: 'WEB-MOUSSE'));
        $shop->neverStocked = (string) $create(new CreateProduct('Neuf', 700, reference: 'WEB-NEUF'));
        $shop->target = (string) $create(new CreateProduct('Lichen', 400, reference: 'WEB-LICHEN'));
        $shop->sleeve = (string) $create(new CreateProduct('Pochette', 0, kind: ProductKind::Supply));
        $restock = $c->get(RestockHandler::class);
        $restock(new Restock($shop->mousse, null, 10, 1_000));
        $restock(new Restock($shop->target, null, 3, 450));
        $restock(new Restock($shop->sleeve, null, 50, 250));
        $shop->event = (string) $c->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $shop->quietEvent = (string) $c->get(ScheduleEventHandler::class)(new ScheduleEvent('Foire', 'Lille', new \DateTimeImmutable('2026-08-01'), new \DateTimeImmutable('2026-08-02')));
        $c->get(OfferSuppliesHandler::class)((string) $c->get(SalesChannelRepository::class)->main()->id(), [$shop->sleeve]);
        $shop->discount = (string) $c->get(CreateDiscountRuleHandler::class)(new DiscountRuleDefinition('Ami', [new ConditionDefinition(1, [new TargetDefinition(TargetDefinition::PRODUCT, $shop->mousse)])], 'amountOff', 100, manual: true));
        $shop->supplier = (string) $c->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie'))->id();

        $shop->firstOrder = $shop->placed($c, 2);
        $shop->secondOrder = $shop->placed($c, 3);
        $shop->suppliedOrder = $shop->placed($c, 1);
        $c->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([$shop->suppliedOrder], [new RequestedLine($shop->sleeve, null, 2)]));
        $shop->supplyLine = (string) $shop->order($c, $shop->suppliedOrder)->supplySet()->items()[0]->id();

        $shop->orderedParcel = $shop->parcel($c, 5, 600);
        $shop->parcelLine = (string) $c->get(SupplierOrderRepository::class)->get(Ulid::fromString($shop->orderedParcel))->lines()[0]->id();
        $shop->receivedParcel = $shop->parcel($c, 4, 480);
        $shop->otherReceivedParcel = $shop->parcel($c, 2, 260);
        foreach ([[$shop->receivedParcel, 4], [$shop->otherReceivedParcel, 2]] as [$parcel, $received]) {
            $line = (string) $c->get(SupplierOrderRepository::class)->get(Ulid::fromString($parcel))->lines()[0]->id();
            $c->get(ReceiveSupplierOrderHandler::class)($parcel, [$line => $received]);
        }

        $c->get(AddConnectionHandler::class)(new ConnectionSettings('website', ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']));
        $shop->import($c, [$shop->sale('W-1'), $shop->unknownSale('W-2')]);
        foreach ($c->get(EntityManagerInterface::class)->getRepository(Order::class)->findAll() as $order) {
            if (array_any($order->lines(), static fn ($line): bool => null === $line->productId() && !$line->isOutsideCatalogue())) {
                $shop->unknownOrder = (string) $order->id();
                $shop->unknownLine = (string) $order->lines()[0]->id();
            }
        }
        $c->get(EntityManagerInterface::class)->flush();
        $request->connection()->commit();

        return $shop;
    }

    /**
     * @return array<string, array{string, string, array<mixed>|null, list<ExternalSale>}>
     */
    public function calls(): array
    {
        $order = fn (string $product, int $quantity): array => ['placedAt' => '2026-07-10T15:00', 'lines' => [['productId' => $product, 'variant' => null, 'quantity' => $quantity]]];
        $sold = [$this->sale('W-1'), $this->unknownSale('W-2')];
        $quietEvent = ['name' => 'Foire', 'location' => 'Lille', 'startDate' => '2026-08-01', 'endDate' => '2026-08-02'];

        return array_map(static fn (array $call): array => [$call[0], $call[1], $call[2] ?? null, $call[3] ?? $sold], [
            'place an order' => ['POST', '/api/orders', $order($this->mousse, 2)],
            'place an order for a never-stocked product' => ['POST', '/api/orders', $order($this->neverStocked, 1)],
            'place an order at an event' => ['POST', '/api/orders', [...$order($this->mousse, 1), 'placedAt' => '2026-08-01T15:00', 'eventId' => $this->quietEvent]],
            'unconfirm an event' => ['PUT', "/api/events/{$this->quietEvent}", [...$quietEvent, 'status' => 'applied']],
            'refund an order' => ['POST', "/api/orders/{$this->firstOrder}/refund"],
            'delete an order' => ['DELETE', "/api/orders/{$this->firstOrder}"],
            'merge two orders' => ['POST', "/api/orders/{$this->firstOrder}/merge", ['orderId' => $this->secondOrder]],
            'grant a discount' => ['POST', "/api/orders/{$this->firstOrder}/discounts", ['ruleId' => $this->discount]],
            'add supplies to an order' => ['POST', '/api/orders/supplies', ['orderIds' => [$this->firstOrder], 'supplies' => [['supplyId' => $this->sleeve, 'variant' => null, 'quantity' => 3]]]],
            'take a supply off an order' => ['DELETE', "/api/orders/{$this->suppliedOrder}/supplies/{$this->supplyLine}"],
            'link a product to a line' => ['PUT', "/api/orders/{$this->unknownOrder}/lines/{$this->unknownLine}/product", ['productId' => $this->mousse]],
            'mark a line outside the catalogue' => ['PUT', "/api/orders/{$this->unknownOrder}/lines/{$this->unknownLine}/outside-catalogue"],
            'split a line' => ['POST', "/api/orders/{$this->unknownOrder}/lines/{$this->unknownLine}/split", ['lines' => [['productId' => $this->mousse, 'variant' => null, 'quantity' => 4]]]],
            'restock by hand' => ['POST', '/api/stock/restock', ['productId' => $this->mousse, 'variant' => null, 'quantity' => 6, 'totalPaid' => 900]],
            'receive a parcel' => ['POST', "/api/supplier-orders/{$this->orderedParcel}/reception", ['lines' => [['lineId' => $this->parcelLine, 'received' => 5]]]],
            'correct a received parcel' => ['PUT', "/api/supplier-orders/{$this->receivedParcel}", ['supplierId' => $this->supplier, 'orderedOn' => '2026-06-01', 'receivedOn' => '2026-06-05', 'currency' => 'EUR', 'lines' => [['productId' => $this->mousse, 'variant' => null, 'quantity' => 4, 'totalPrice' => 520, 'received' => 3]]]],
            'merge two received parcels' => ['POST', "/api/supplier-orders/{$this->receivedParcel}/merge", ['orderId' => $this->otherReceivedParcel]],
            'delete a parcel not received' => ['DELETE', "/api/supplier-orders/{$this->orderedParcel}"],
            'count the stock' => ['POST', "/api/events/{$this->event}/stock-checks", ['items' => [['productId' => $this->mousse, 'variant' => null, 'counted' => 6]]]],
            'import a new sale' => ['POST', '/api/services/website/import', null, [...$sold, $this->sale('W-3')]],
            'import a refused sale beside a new one' => ['POST', '/api/services/website/import', null, [...$sold, $this->refusedSale('W-3'), $this->sale('W-4')]],
            'import a cancellation' => ['POST', '/api/services/website/import', null, [$this->sale('W-1', cancelled: true), $this->unknownSale('W-2')]],
            'move a product onto another' => ['POST', "/api/products/{$this->mousse}/move-variant", ['targetProductId' => $this->target]],
        ]);
    }

    private function placed(ContainerInterface $c, int $quantity): string
    {
        return (string) $c->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable(self::PLACED_AT), [new RequestedLine($this->mousse, null, $quantity)]))->id();
    }

    private function parcel(ContainerInterface $c, int $quantity, int $price): string
    {
        return (string) $c->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($this->supplier, new \DateTimeImmutable('2026-06-01'), [new PurchaseLine($this->mousse, null, $quantity, $price)]));
    }

    private function order(ContainerInterface $c, string $id): Order
    {
        return $c->get(OrderRepository::class)->get(Ulid::fromString($id));
    }

    /**
     * @param list<ExternalSale> $sales
     */
    private function import(ContainerInterface $c, array $sales): void
    {
        $c->get(FakeWebsiteGateway::class)->willReturn($sales);
        $c->get(ImportSalesHandler::class)('website');
    }

    private function sale(string $id, bool $cancelled = false): ExternalSale
    {
        return new ExternalSale($id, $id, new \DateTimeImmutable('2026-07-20 10:00'), [new ExternalLine('WEB-MOUSSE', 'Mousse', Money::cents(400), 1, sku: 'WEB-MOUSSE')], Money::cents(400), Money::zero(), fee: Money::zero(), cancelledAt: $cancelled ? new \DateTimeImmutable('2026-07-21 10:00') : null);
    }

    private function refusedSale(string $id): ExternalSale
    {
        return new ExternalSale($id, $id, new \DateTimeImmutable('2026-07-20 10:30'), [new ExternalLine('WEB-MOUSSE', 'Mousse', Money::cents(400), 1, sku: 'WEB-MOUSSE')], Money::cents(400), Money::cents(-100), fee: Money::zero());
    }

    private function unknownSale(string $id): ExternalSale
    {
        return new ExternalSale($id, $id, new \DateTimeImmutable('2026-07-20 11:00'), [new ExternalLine('typed', '', Money::cents(1_500), 1)], Money::cents(1_500), Money::zero(), fee: Money::zero());
    }
}
