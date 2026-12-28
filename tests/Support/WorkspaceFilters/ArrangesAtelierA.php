<?php

declare(strict_types=1);

namespace App\Tests\Support\WorkspaceFilters;

use App\Accounting\Application\DeclareArtistAuthorYear\DeclareArtistAuthorYearHandler;
use App\Accounting\Application\DeclarePeriod\DeclarePeriodHandler;
use App\Commission\Application\AttachDocument\AttachDocumentHandler;
use App\Commission\Application\CreateCommission\CreateCommission;
use App\Commission\Application\CreateCommission\CreateCommissionHandler;
use App\Commission\Application\CreateCustomer\CreateCustomer;
use App\Commission\Application\CreateCustomer\CreateCustomerHandler;
use App\Commission\Application\DefineDocumentSettings\DefineDocumentSettingsHandler;
use App\Commission\Application\GenerateDocument\GenerateDocumentHandler;
use App\Commission\Application\MarkCommissionPaid\MarkCommissionPaidHandler;
use App\Commission\Application\UploadTemplate\UploadTemplateHandler;
use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\CommissionItem;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\CustomerKind;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\SellerDetails;
use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\DeclineDesign\DeclineDesignHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Discount\Application\CreateDiscountRule\CreateDiscountRuleHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Domain\EventStatus;
use App\Identity\Domain\Workspace;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Domain\ExternalItem;
use App\Integration\Infrastructure\Persistence\Doctrine\DoctrineServiceConnectionRepository;
use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Infrastructure\Persistence\Doctrine\DoctrineOrderRepository;
use App\Planning\Application\CommissionWork\CommissionWorkInput;
use App\Planning\Application\CommissionWork\Save\SaveCommissionWorkHandler;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettings;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettingsHandler;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionRelease;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionReleaseHandler;
use App\Planning\Application\PlanDesignRelease\PlanDesignRelease;
use App\Planning\Application\PlanDesignRelease\PlanDesignReleaseHandler;
use App\Planning\Application\PlanRestock\PlanRestock;
use App\Planning\Application\PlanRestock\PlanRestockHandler;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\SyncedTask;
use App\Planning\Domain\TaskContent;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\SetChannelPrice\SetChannelPriceHandler;
use App\Product\Domain\ProductKind;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\GetSupplierOrder\GetSupplierOrderHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\ReceiveSupplierOrder\ReceiveSupplierOrderHandler;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Reference\Application\ChangeReferenceFormat\ChangeReferenceFormat;
use App\Reference\Application\ChangeReferenceFormat\ChangeReferenceFormatHandler;
use App\Reference\Domain\ReferenceKind;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\ChannelKind;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\DiscountRules;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\TestMoment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Uid\Ulid;

trait ArrangesAtelierA
{
    private static function arrangeInAtelierA(): Arranged
    {
        $member = self::actAsMemberOf('Atelier A')->id();
        $container = self::getContainer();
        $category = $container->get(CreateCategoryHandler::class)('Print');
        $product = self::createProduct('Forêt', 1_500, 400, categoryId: (string) $category->id(), reference: 'FOR');
        $free = self::createProduct('Bruyère', 800, categoryId: (string) $category->id());
        $event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon espéré', 'Lille', new \DateTimeImmutable('2030-05-04'), new \DateTimeImmutable('2030-05-05'), status: EventStatus::Applied));
        $rule = (string) $container->get(CreateDiscountRuleHandler::class)(DiscountRules::fixedPrice('2 prints', 2_500, DiscountRules::product($product, 2)));
        $order = (string) $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 15:00'), [new RequestedLine($product, null, 1)]))->id();
        $sleeve = (string) $container->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, categoryId: (string) $container->get(CreateCategoryHandler::class)('Pochette')->id(), kind: ProductKind::Supply));
        $container->get(OfferSuppliesHandler::class)((string) $container->get(SalesChannelRepository::class)->main()->id(), [$sleeve]);
        $container->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([$order], [new RequestedLine($sleeve, null, 3)]));
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 16:00'), [new RequestedLine($product, null, 2)]));
        $channel = (string) $container->get(CreateChannelHandler::class)('Boutique', ChannelKind::Online, 'etsy');
        $container->get(SetChannelPriceHandler::class)($product, $channel, 1_800);
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2031-06-01 10:00'), [new RequestedLine($free, null, 1)], channelId: $channel));
        $collection = (string) $container->get(CreateCollectionHandler::class)('Automne', null);
        $design = (string) $container->get(CreateDesignHandler::class)(new CreateDesign('Feuilles', $collection));
        $container->get(CreateDesignHandler::class)(new CreateDesign('Seule', null));
        $container->get(DeclineDesignHandler::class)($design, (string) $category->id());
        $container->get(ValidateDesignHandler::class)($design);
        $container->get(PlanDesignReleaseHandler::class)(new PlanDesignRelease($design, null, $event, [new PlannedStep('Print', 2)]));
        $container->get(DefinePlanningSettingsHandler::class)(new DefinePlanningSettings([], 3));
        $release = (string) $container->get(PlanCollectionReleaseHandler::class)(new PlanCollectionRelease($collection, null, $event, [new PlannedStep('Print', 2)]));
        $supplier = (string) $container->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie'))->id();
        $restock = (string) $container->get(PlanRestockHandler::class)(new PlanRestock($supplier, null, $event, 5));
        $container->get(RestockHandler::class)(new Restock($product, null, 10, 5_000));
        $container->get(RestockHandler::class)(new Restock($sleeve, null, 10, 1_000));
        $check = (string) $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($event, [new CountedItem($product, null, 5), new CountedItem($sleeve, null, 0)]));
        $supplierOrder = (string) $container->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplier, new \DateTimeImmutable('2030-03-01'), [new PurchaseLine($product, null, 10, 300)], restockId: $restock));
        $lines = $container->get(GetSupplierOrderHandler::class)($supplierOrder)->lines;
        $container->get(ReceiveSupplierOrderHandler::class)($supplierOrder, [$lines[0]['id'] => 10]);
        $container->get(DeclarePeriodHandler::class)('2026-07');
        $container->get(DeclareArtistAuthorYearHandler::class)(2025);
        $container->get(ChangeReferenceFormatHandler::class)(new ChangeReferenceFormat(ReferenceKind::Order, 'A-{number}', false));
        ExternalSales::connect($container->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
        $container->get(ImportSalesHandler::class)('sumup');

        $customer = (string) $container->get(CreateCustomerHandler::class)(new CreateCustomer(CustomerKind::Private, 'Camille Roux', new ContactDetails(), new BillingAddress(), new BusinessDetails()))->id();
        $commission = (string) $container->get(CreateCommissionHandler::class)(new CreateCommission($customer, 'Portrait', new \DateTimeImmutable('2030-03-02'), null, [new CommissionItem('Portrait', 1, Money::cents(4_500))]))->id();
        $container->get(SaveCommissionWorkHandler::class)(new CommissionWorkInput($commission, 1, 0, new \DateTimeImmutable('2030-01-07'), null));
        $container->get(AttachDocumentHandler::class)($commission, DocumentKind::Quote, '%PDF-1.7');
        $container->get(DefineDocumentSettingsHandler::class)(new SellerDetails('Lou EI', '1 rue', '12345678900012', 'TVA', 'comptant'), 1);
        foreach (DocumentKind::cases() as $kind) {
            $container->get(UploadTemplateHandler::class)($kind, (string) file_get_contents(\dirname(__DIR__, 3).'/src/Commission/Infrastructure/Document/example.fr.docx'));
        }
        $invoiced = (string) $container->get(CreateCommissionHandler::class)(new CreateCommission((string) $container->get(CreateCustomerHandler::class)(new CreateCustomer(CustomerKind::Private, 'Noa', new ContactDetails(), new BillingAddress('1 rue', '59000', 'Lille'), new BusinessDetails()))->id(), 'Fresque', new \DateTimeImmutable('2030-03-02'), null, [new CommissionItem('Fresque', 1, Money::cents(4_500))]))->id();
        $container->get(MarkCommissionPaidHandler::class)($invoiced, new \DateTimeImmutable('2026-01-15'));
        $container->get(GenerateDocumentHandler::class)($invoiced, DocumentKind::Invoice);
        $container->get(GenerateDocumentHandler::class)($invoiced, DocumentKind::Quote);

        $entityManager = $container->get(EntityManagerInterface::class);
        $workspace = $entityManager->getRepository(Workspace::class)->findOneBy(['name' => 'Atelier A']);
        self::assertInstanceOf(Workspace::class, $workspace);
        $linked = ExternalItem::seen($workspace, 'etsy', ExternalItem::keyOf('L1', null), 'L1', 'Listing', null, TestMoment::get());
        $linked->link(new ItemKey(self::ulid($product), null));
        $unlinked = ExternalItem::seen($workspace, 'etsy', ExternalItem::keyOf('L2', null), 'L2', 'Other listing', null, TestMoment::get());
        $mossyLink = MossyDewLink::of($workspace, $member, 'sealed');
        $mossyLink->chooseProject('project');
        $entityManager->persist($mossyLink);
        $entityManager->persist(SyncedTask::of($mossyLink, self::ulid($release), 'Print', 't1', new TaskContent('Print', null, null, 'project', false)));
        $entityManager->persist($linked);
        $entityManager->persist($unlinked);
        $entityManager->flush();
        $entityManager->getConnection()->executeStatement("UPDATE supplier_order_line SET variant = 'Vert'");
        $entityManager->getConnection()->executeStatement("UPDATE service_connection SET token_expires_at = '2030-01-01' WHERE service = 'sumup'");
        $declined = $entityManager->getConnection()->fetchOne('SELECT product_id FROM design_rendition WHERE product_id IS NOT NULL');
        self::assertIsString($declined);
        $connection = $container->get(DoctrineServiceConnectionRepository::class)->get('sumup');
        $orderReference = $container->get(DoctrineOrderRepository::class)->get(self::ulid($order))->reference();
        $mainChannel = (string) $container->get(SalesChannelRepository::class)->main()->id();
        $entityManager->getConnection()->executeStatement('UPDATE "order" SET applied_discounts = ?::jsonb WHERE id = ?', [json_encode([['label' => '2 prints', 'ruleId' => $rule, 'amount' => 100]], \JSON_THROW_ON_ERROR), self::ulid($order)->toRfc4122()]);
        $member = (string) $member;
        $mossyLink = (string) $mossyLink->id();
        $entityManager->clear();

        return new Arranged([
            'category' => (string) $category->id(),
            'categoryCode' => $category->code(),
            'item' => (string) $unlinked->id(),
            'connection' => (string) $connection->id(),
            'declined' => Ulid::fromString($declined)->toBase32(),
        ] + compact('member', 'mossyLink', 'orderReference', 'mainChannel', 'product', 'free', 'sleeve', 'rule', 'release', 'check', 'event', 'order', 'channel', 'collection', 'design', 'supplier', 'restock', 'supplierOrder', 'customer', 'commission', 'invoiced'));
    }

    /**
     * @param \Closure(ContainerInterface, Arranged): mixed $read
     */
    private static function sees(\Closure $read, ContainerInterface $container, Arranged $world): bool
    {
        try {
            $result = $read($container, $world);
        } catch (NotFound) {
            return false;
        }

        return !\in_array($result, [null, [], 0, false, ''], true);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $entity
     *
     * @return T
     */
    private static function reference(ContainerInterface $container, string $entity, string $id): object
    {
        $reference = $container->get(EntityManagerInterface::class)->getReference($entity, self::ulid($id));
        self::assertInstanceOf($entity, $reference);

        return $reference;
    }

    private static function ulid(string $id): Ulid
    {
        return Ulid::fromString($id);
    }
}
