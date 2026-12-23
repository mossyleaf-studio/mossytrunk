<?php

declare(strict_types=1);

namespace App\Fixtures\Story;

use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionItem;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerKind;
use App\Design\Domain\Design;
use App\Design\Domain\DesignCollection;
use App\Design\Domain\Format;
use App\Discount\Application\DiscountTargets;
use App\Discount\Domain\BasketLine;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\DiscountCalculator;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountTrigger;
use App\Discount\Domain\ValidityPeriod;
use App\Event\Domain\Event;
use App\Fixtures\Factory\CategoryFactory;
use App\Fixtures\Factory\DiscountRuleFactory;
use App\Fixtures\Factory\EventFactory;
use App\Fixtures\Factory\ProductFactory;
use App\Fixtures\Factory\UserFactory;
use App\Fixtures\Factory\WorkspaceFactory;
use App\Identity\Domain\Workspace;
use App\Integration\Application\ConnectionSecrets;
use App\Integration\Domain\ExternalItem;
use App\Integration\Domain\SalesContext;
use App\Integration\Domain\ServiceConnection;
use App\Integration\Domain\UnknownItems;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\PaymentMethod;
use App\Planning\Domain\PlacedOrder;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\PlanningSettings;
use App\Planning\Domain\Release;
use App\Planning\Domain\Restock;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Purchasing\Domain\PurchasedItem;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierOrder;
use App\Sales\Domain\PriceAdjustment;
use App\Sales\Domain\SalesChannel;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCount;
use App\Stock\Domain\StockItem;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;
use Zenstruck\Foundry\Story;

use function Zenstruck\Foundry\faker;

final class ConventionSeasonStory extends Story
{
    private Workspace $workspace;

    private SalesChannel $market;

    private Product $sleeve;
    private Product $envelope;

    /** @var array<string, StockItem> */
    private array $stock = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DiscountCalculator $discountCalculator,
        private readonly ConnectionSecrets $connectionSecrets,
    ) {
    }

    public function build(): void
    {
        faker()->seed(2026);

        $workspace = WorkspaceFactory::createOne(['name' => 'Atelier Mousse']);
        UserFactory::createOne(['accountId' => 'demo', 'email' => 'demo@mossytrunk.local', 'workspace' => $workspace]);
        $this->workspace = $workspace;
        $this->market = $this->entityManager->getRepository(SalesChannel::class)->findOneBy(['workspace' => $workspace, 'main' => true]) ?? throw new \LogicException('The workspace has no main channel.');

        $colorIndex = 0;
        $category = static function (string $name, string $code) use ($workspace, &$colorIndex): Category {
            return CategoryFactory::createOne(['workspace' => $workspace, 'name' => $name, 'code' => $code, 'color' => Category::paletteColor($colorIndex++)]);
        };
        $sticker = $category('Sticker', 'STI');
        $print = $category('Print', 'PRI');

        $stickers = [
            $this->product('STI-MOUSSE', 'Mousse', 400, 60, category: $sticker),
            $this->product('STI-FOUGERE', 'Fougère', 400, 60, category: $sticker),
            $this->product('STI-CHAMPIGNON', 'Champignon', 400, 60, category: $sticker),
            $this->product('STI-HOLO', 'Holographique', 600, 120, category: $sticker),
        ];
        $prints = [
            $this->product('PRI-FORET', 'Forêt', 1_500, 350, ['A5', 'A4', 'A3'], $print),
            $this->product('PRI-RIVIERE', 'Rivière', 1_500, 350, ['A5', 'A4', 'A3'], $print),
        ];
        $others = [
            $this->product('TSH-LICHEN', 'Lichen', 2_500, 1_100, ['S', 'M', 'L', 'XL'], $category('T-shirt', 'TSH')),
            $this->product('TOT-BAG', 'Mousse', 1_500, 600, ['Naturel', 'Noir'], $category('Tote bag', 'TOT')),
            $this->product('PIN-ESCARGOT', 'Escargot', 800, 250, category: $category('Pin\'s', 'PIN')),
            $this->product('ZIN-SOUS-BOIS', 'Sous-bois', 1_000, 0, category: $category('Zine', 'ZIN')),
            $this->product('ORI-CLAIRIERE', '« Clairière »', 12_000, 0, category: $category('Aquarelle originale', 'AQU')),
        ];
        $catalogue = [...$stickers, ...$prints, ...$others];
        $bestseller = $this->product('STI-BRUYERE', 'Bruyère', 400, 60, category: $sticker);
        $newcomer = $this->product('STI-AURORE', 'Aurore', 400, 60, category: $sticker);
        $cheap = $this->product('STI-PASTILLE', 'Pastille', 200, 60, category: $sticker);
        $rare = $this->product('STI-ROSEE', 'Rosée', 400, 60, category: $sticker);
        $unsold = $this->product('STI-MIRAGE', 'Mirage', 400, 60, category: $sticker);
        $premium = $this->product('STI-BRUME', 'Brume', 1_200, 100, category: $sticker);

        $packaging = $category('Emballage', 'EMB');
        $packaging->prefixNames(false);
        $stationery = $category('Papeterie', 'PAP');
        $stationery->prefixNames(false);
        $this->sleeve = $this->supply('EMB-POCHETTE', 'Pochette', 5, ['Petite', 'Grande'], $packaging);
        $this->envelope = $this->supply('EMB-ENVELOPPE', 'Enveloppe kraft', 25, [], $packaging);
        $flyer = $this->supply('PAP-FLYER', 'Flyer', 8, [], $stationery);
        $this->market->offerSupplies([$this->sleeve]);

        $rule = static fn (string $name, array $conditions, DiscountAction $action, ?ValidityPeriod $validity = null): DiscountRule => DiscountRuleFactory::createOne([
            'workspace' => $workspace,
            'name' => $name,
            'conditions' => $conditions,
            'action' => $action,
            'validity' => $validity,
        ]);
        $rules = [
            $rule('3 stickers pour 10 €', [DiscountTargets::on(3, $sticker)], DiscountAction::fixedPrice(Money::cents(1_000))),
            $rule('2 prints et 1 sticker pour 30 €', [DiscountTargets::on(2, $print), DiscountTargets::on(1, $sticker)], DiscountAction::fixedPrice(Money::cents(3_000))),
            $rule('Prints A3 : −10 %', [DiscountTargets::on(1, $print, 'A3')], DiscountAction::percentOff(1_000)),
            $rule('3 au choix parmi Forêt, Rivière et zines : −2 €', [new ConditionSpec(3, [DiscountTargets::product($prints[0]), DiscountTargets::product($prints[1]), DiscountTargets::category($others[3]->category())])], DiscountAction::amountOff(Money::cents(200))),
            $rule('T-shirt et tote bag : −5 €', [DiscountTargets::on(1, $others[0]), DiscountTargets::on(1, $others[1])], DiscountAction::amountOff(Money::cents(500))),
            $rule(
                'Pin\'s et zine : −10 % (Angoulême)',
                [DiscountTargets::on(1, $others[2]), DiscountTargets::on(1, $others[3])],
                DiscountAction::percentOff(1_000),
                ValidityPeriod::between(new \DateTimeImmutable('-45 days'), new \DateTimeImmutable('-44 days')),
            ),
        ];
        DiscountRuleFactory::createOne(['workspace' => $workspace, 'name' => 'Cadeau', 'action' => DiscountAction::percentOff(10_000), 'trigger' => DiscountTrigger::Manual]);

        $events = [
            EventFactory::new()->withExpenses(['Stand' => 18_000, 'Train' => 9_400, 'Hôtel (2 nuits)' => 16_000, 'Repas' => 4_500])
                ->create(['workspace' => $workspace, 'name' => 'Japan Expo', 'location' => 'Paris Nord Villepinte', 'period' => EventFactory::during('-80 days', '-77 days')]),
            EventFactory::new()->withExpenses(['Stand' => 6_000, 'Essence' => 3_200])
                ->create(['workspace' => $workspace, 'name' => 'Festival de la BD', 'location' => 'Angoulême', 'period' => EventFactory::during('-45 days', '-44 days')]),
            EventFactory::new()->withExpenses(['Emplacement' => 2_500])
                ->create(['workspace' => $workspace, 'name' => 'Marché des créateurs', 'location' => 'Lyon', 'period' => EventFactory::during('-12 days', '-12 days')]),
            EventFactory::new()->withExpenses(['Stand (acompte)' => 5_000])
                ->create(['workspace' => $workspace, 'name' => 'Salon fantastique', 'location' => 'Lille', 'period' => EventFactory::during('+20 days', '+21 days')]),
        ];

        $received = new \DateTimeImmutable('-100 days');
        foreach ([...$stickers, $others[2], $others[3], $rare, $unsold, $premium] as $product) {
            $this->receive($product, null, 400, $received);
        }
        $this->receive($bestseller, null, 150, $received);
        $this->receive($cheap, null, 400, $received);
        $this->receive($newcomer, null, 40, new \DateTimeImmutable('-14 days'));
        foreach ($prints as $product) {
            foreach ($product->variants() as $variant) {
                $this->receive($product, $variant, 60, $received);
            }
        }
        foreach ([$others[0], $others[1]] as $product) {
            foreach ($product->variants() as $variant) {
                $this->receive($product, $variant, 40, $received);
            }
        }
        foreach ($this->sleeve->variants() as $variant) {
            $this->receive($this->sleeve, $variant, 600, $received);
        }
        $this->receive($this->envelope, null, 100, $received);
        $this->receive($flyer, null, 500, $received);

        $this->sellDuring($events[0], $catalogue, $rules, 120);
        $this->receive($stickers[0], null, 100, new \DateTimeImmutable('-60 days'), 80);
        $this->sellDuring($events[1], $catalogue, $rules, 60);
        $this->sellDuring($events[2], $catalogue, $rules, 30);
        $this->soldAtEvents($events, $bestseller, $newcomer, $cheap, $rare, $premium);

        $pins = $this->stockOf($others[2], null);
        $forestA4 = $this->stockOf($prints[0], 'A4');
        $flyers = $this->stockOf($flyer, null);
        $this->entityManager->persist(StockCheck::take($this->workspace, $events[2]->id(), new \DateTimeImmutable('-11 days'), [
            new StockCount($flyers, $flyers->onHand() - 35, $flyer->buyingPrice()),
            new StockCount($pins, $pins->onHand() - 2, $others[2]->buyingPrice()),
            new StockCount($forestA4, max(0, $forestA4->onHand()), $prints[0]->buyingPrice()),
        ]));

        $this->commissions();
        $this->purchase($prints, $others[0], $events[3]);
        $this->designs($sticker, $print, $stickers[0], $events[3]);
        $this->etsy($stickers, $prints[0]);
        $this->website($stickers, $prints[0]);

        $this->entityManager->flush();
    }

    /**
     * @param list<string> $variants
     */
    private function product(string $reference, string $name, int $selling, int $buying, array $variants = [], ?Category $category = null): Product
    {
        $product = ProductFactory::createOne([
            'workspace' => $this->workspace,
            'category' => $category ?? throw new \LogicException('Every product has a type.'),
            'reference' => $reference,
            'name' => $name,
            'sellingPrice' => Money::cents($selling),
            'variants' => $variants,
        ]);
        $product->bought(Money::cents($buying));

        return $product;
    }

    /**
     * @param list<string> $variants
     */
    private function supply(string $reference, string $name, int $buying, array $variants, Category $category): Product
    {
        $supply = $this->persisted(Product::supply($this->workspace, $reference, $name, $category, new \DateTimeImmutable(), $category->offerVariants($variants)));
        $supply->bought(Money::cents($buying));

        return $supply;
    }

    private function packInto(Order $order, string $sleeve, bool $posted): void
    {
        $supplies = [$this->sleeve->sellable($sleeve)];
        if ($posted) {
            $supplies[] = $this->envelope->sellable(null);
        }
        foreach ($supplies as $supply) {
            $product = $supply->productId?->equals($this->envelope->id()) ? $this->envelope : $this->sleeve;
            $order->supplySet()->add($supply, 1, $this->stockOf($product, $supply->variant)->withdraw(1, $supply->buyingPrice));
        }
    }

    /**
     * @param list<Product> $stickers
     */
    private function etsy(array $stickers, Product $forest): void
    {
        $shop = $this->persisted(SalesChannel::open($this->workspace, 'Boutique Etsy', new \DateTimeImmutable(), service: 'etsy'));
        $shop->addCost('Frais de transaction', ChannelCostKind::Fixed, 20);
        $shop->addCost('Commission Etsy', ChannelCostKind::Percent, 650);
        $shop->offerSupplies([$this->sleeve, $this->envelope]);
        foreach ([...$stickers, $forest] as $product) {
            foreach ($product->prices()->formats() ?: [null] as $format) {
                $product->prices()->setOn($shop->id(), PriceAdjustment::byCents(100)->applyTo($product->prices()->current($format)), new \DateTimeImmutable(), $format);
            }
        }
        foreach ([[-40, $stickers[0], 3, 0, 350], [-25, $forest, 1, 150, 490], [-6, $stickers[3], 2, 0, 350]] as [$daysAgo, $product, $quantity, $discount, $shipping]) {
            $variant = $product->hasVariants() ? 'A4' : null;
            $item = $product->prices()->sellableOn($shop->id(), $variant);
            $placedAt = new \DateTimeImmutable(\sprintf('%d days 14:00', $daysAgo));
            $receiptId = (string) (3_100_000_000 + abs($daysAgo));
            $order = $this->persisted(Order::imported(self::reference('CMD', $placedAt), $this->workspace, null, $shop->id(), [(new OrderedItem($item, $quantity))->costing($this->stockOf($product, $variant)->withdraw($quantity, $item->buyingPrice))], new ImportedReceipt('etsy', $receiptId, 'ETSY-'.$receiptId, $placedAt, $item->sellingPrice->multiply($quantity)->subtract(Money::cents($discount)), Money::cents($shipping), PaymentMethod::Card, null, [], 'Remise Etsy', CostLabel::of('Frais')), $shop->rates()));
            $this->packInto($order, $product->hasVariants() ? 'Grande' : 'Petite', true);
            $order->stamp(Money::cents($product->hasVariants() ? 232 : 139));
        }
        $this->entityManager->persist(ServiceConnection::create($this->workspace, 'etsy', ['keystring' => 'mossydemo'], SalesContext::Online, UnknownItems::LinkByHand, new \DateTimeImmutable()));
        $this->entityManager->persist(ExternalItem::seen($this->workspace, 'etsy', ExternalItem::keyOf('1500000042', 'Noir'), '1500000042', 'Tote bag brodé mousse forestière — coton bio', 'Noir', new \DateTimeImmutable('-6 days')));
    }

    /**
     * @param list<Product> $stickers
     */
    private function website(array $stickers, Product $forest): void
    {
        $shop = $this->persisted(SalesChannel::open($this->workspace, 'Site web', new \DateTimeImmutable(), service: 'website'));
        $shop->addCost('Frais de paiement SumUp', ChannelCostKind::Percent, 250);
        $shop->offerSupplies([$this->sleeve, $this->envelope]);
        foreach ([...$stickers, $forest] as $product) {
            foreach ($product->prices()->formats() ?: [null] as $format) {
                $product->prices()->setOn($shop->id(), PriceAdjustment::byCents(50)->applyTo($product->prices()->current($format)), new \DateTimeImmutable(), $format);
            }
        }
        $sales = [
            [-30, null, 'ML-4F7W-2KHD', $stickers[1], 4, 0, 250],
            [-18, null, 'ML-9R3C-6TQM', $forest, 1, 200, 490],
            [-9, -8, 'ML-5N8X-1BVJ', $stickers[2], 2, 0, 250],
            [-2, null, 'ML-2G6Y-8PZE', $stickers[3], 3, 0, 250],
        ];
        foreach ($sales as [$daysAgo, $cancelledDaysAgo, $saleId, $product, $quantity, $discount, $shipping]) {
            $variant = $product->hasVariants() ? 'A4' : null;
            $item = $product->prices()->sellableOn($shop->id(), $variant);
            $stock = $this->stockOf($product, $variant);
            $placedAt = new \DateTimeImmutable(\sprintf('%d days 19:30', $daysAgo));
            $order = $this->persisted(Order::imported(self::reference('CMD', $placedAt), $this->workspace, null, $shop->id(), [(new OrderedItem($item, $quantity))->costing($stock->withdraw($quantity, $item->buyingPrice))], new ImportedReceipt('website', $saleId, $saleId, $placedAt, $item->sellingPrice->multiply($quantity)->subtract(Money::cents($discount)), Money::cents($shipping), PaymentMethod::Card, Money::zero(), [], 'Remise Site web', CostLabel::of('Frais Site web')), $shop->rates()));
            if (null !== $cancelledDaysAgo) {
                $cancelledAt = new \DateTimeImmutable(\sprintf('%d days 09:00', $cancelledDaysAgo));
                $order->cancel($cancelledAt);
                $stock->takeBack($quantity, $order->figures()->costOfGoods(), $cancelledAt, $order->id());

                continue;
            }
            $this->packInto($order, $product->hasVariants() ? 'Grande' : 'Petite', true);
            $order->stamp(Money::cents($product->hasVariants() ? 232 : 139));
        }
        $connection = $this->persisted(ServiceConnection::create($this->workspace, 'website', ['address' => 'http://host.docker.internal:8094'], SalesContext::Online, UnknownItems::LinkByHand, new \DateTimeImmutable()));
        $this->connectionSecrets->keep($connection, 'token', 'dev-mossytrunk-token-0123456789abcdef');
    }

    private function designs(Category $sticker, Category $print, Product $moss, Event $upcoming): void
    {
        $square = $this->format('Tirage 15×15', $print, 1_200, [], ['Recadrage carré', 'Fond perdu 3 mm', 'Profil couleur CMJN']);
        $glossy = $this->format('Sticker brillant', $sticker, 400, [], ['Détourage', 'Contour de découpe']);
        $this->format('Sticker mat', $sticker, 450, [], ['Détourage', 'Contour de découpe', 'Contraste renforcé']);

        $undergrowth = $this->persisted(DesignCollection::start($this->workspace, 'Sous-bois', 'Collection d\'automne : champignons, lichens, fougères.'));
        $lichen = $this->persisted(Design::start($this->workspace, 'Lichen', new \DateTimeImmutable(), $undergrowth, 'Palette vert-de-gris, texture papier.'));
        $lichenPrint = $lichen->decline($square, new \DateTimeImmutable());
        $lichen->tick($lichenPrint->id(), 'Recadrage carré', true);
        $lichen->decline($glossy, new \DateTimeImmutable());
        $cepe = $this->persisted(Design::start($this->workspace, 'Cèpe', new \DateTimeImmutable(), $undergrowth));
        $cepeSticker = $cepe->decline($glossy, new \DateTimeImmutable());
        $cepe->tick($cepeSticker->id(), 'Détourage', true);
        $cepe->tick($cepeSticker->id(), 'Contour de découpe', true);

        $steps = [
            new PlannedStep('Finaliser les fichiers', 0.5, perDesign: true),
            new PlannedStep('Commander l\'impression', 10, waiting: true),
            new PlannedStep('Contrôler et conditionner', 2),
            new PlannedStep('Photos et annonce', 2),
        ];
        $template = PlanningSettings::of($this->workspace);
        $template->define($steps, PlanningSettings::DEFAULT_READY_DAYS_BEFORE, PlanningSettings::DEFAULT_REST_DAY);
        $this->persisted($template);
        $this->persisted(Release::ofCollection($this->workspace, $undergrowth->id(), null, $upcoming->id(), [$steps[0]->withDone(true), ...\array_slice($steps, 1)]));

        $this->persisted(Design::start($this->workspace, 'Héron', new \DateTimeImmutable(), null, 'Idée de la brocante de Lyon.'))->workOn(false);
        $this->persisted(Design::start($this->workspace, $moss->name(), new \DateTimeImmutable(), $undergrowth))->adopt($glossy, $moss->id(), $moss->name(), $moss->sellingPrice(), $glossy->category()->offerVariants($moss->variants()), new \DateTimeImmutable('-30 days'));
    }

    /**
     * @param list<string> $variants
     * @param list<string> $adaptations
     */
    private function format(string $name, Category $category, int $selling, array $variants, array $adaptations): Format
    {
        return $this->persisted(Format::create($this->workspace, $name, $category, Money::cents($selling), $category->offerVariants($variants), $adaptations));
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function persisted(object $entity): object
    {
        $this->entityManager->persist($entity);

        return $entity;
    }

    private function commissions(): void
    {
        $camille = Customer::create($this->workspace, CustomerKind::Private, 'Camille Roux', new ContactDetails('camille.roux@example.test', '06 12 34 56 78'), new BillingAddress('12 rue des Fougères', '69004', 'Lyon', 'France'));
        $bookshop = Customer::create($this->workspace, CustomerKind::Business, 'Librairie La Clairière', new ContactDetails('commandes@la-clairiere.test'), new BillingAddress('3 place du Marché', '38000', 'Grenoble', 'France'), new BusinessDetails('Sam Petit', '12345678900012', 'FR00123456789'));
        $noa = Customer::create($this->workspace, CustomerKind::Private, 'Noa Bernard');
        foreach ([$camille, $bookshop, $noa] as $customer) {
            $this->entityManager->persist($customer);
        }

        $portrait = Commission::create($this->workspace, $camille, 'Portrait de famille', new \DateTimeImmutable('-40 days'), 'Format A3, fond forêt.', [
            new CommissionItem('Portrait à l’aquarelle', 1, Money::cents(12_000)),
            new CommissionItem('Personnage supplémentaire', 2, Money::cents(2_500)),
        ]);
        $portrait->markPaid(new \DateTimeImmutable('-30 days'), new \DateTimeImmutable());
        $this->entityManager->persist($portrait);
        $this->entityManager->persist(Commission::create($this->workspace, $bookshop, 'Affiches de la rentrée', new \DateTimeImmutable('-12 days'), null, [
            new CommissionItem('Illustration originale', 1, Money::cents(25_000), "Trois esquisses au choix\nFichier prêt à imprimer"),
            new CommissionItem('Tirage A2', 10, Money::cents(1_200)),
            new CommissionItem('Croquis préparatoire', 1, Money::zero()),
        ]));
        $this->entityManager->persist(Commission::create($this->workspace, $noa, 'Carte de vœux', new \DateTimeImmutable('-3 days'), null, [
            new CommissionItem('Carte illustrée', 30, Money::cents(250)),
        ]));
    }

    /**
     * @param list<Product> $prints
     */
    private function purchase(array $prints, Product $tshirt, Event $upcoming): void
    {
        $printer = Supplier::create($this->workspace, 'Imprimerie du Lac', 'commandes@imprimerie-du-lac.test', 'Tirages giclée, délai 10 jours.', 10);
        $textile = Supplier::create($this->workspace, 'Atelier Textile', '04 78 00 00 00');
        $this->entityManager->persist($printer);
        $this->entityManager->persist($textile);

        $received = SupplierOrder::place(self::reference('CMF', new \DateTimeImmutable('-20 days')), $printer, new \DateTimeImmutable('-20 days'), [
            new PurchasedItem($prints[0]->sellable('A3'), 10, Money::cents(4_500)),
            new PurchasedItem($prints[1]->sellable('A4'), 20, Money::cents(6_000)),
        ], Money::cents(1_000), Money::cents(1_200));
        [$forest, $river] = $received->lines();
        $receivedAt = new \DateTimeImmutable('-8 days');
        $received->receive([(string) $forest->id() => 12, (string) $river->id() => 19], $receivedAt);
        foreach ([[$prints[0], 'A3', $forest], [$prints[1], 'A4', $river]] as [$product, $variant, $line]) {
            $lot = $this->stockOf($product, $variant)->receive((int) $line->receivedQuantity(), $line->landedCost(), LotOrigin::SupplierOrder, $receivedAt, $received->id());
            $product->bought($lot->unitCost());
        }
        $this->entityManager->persist($received);

        $this->persisted(Restock::plan($this->workspace, $printer->id(), 'Tirages A3 Forêt', $upcoming->id(), 10));
        $ordered = Restock::plan($this->workspace, $printer->id(), 'Tirages A4 Rivière', $upcoming->id(), 10);
        $ordered->orderedThrough(new PlacedOrder($received->id(), $printer->id(), $received->orderedOn()), $printer->name());
        $this->persisted($ordered);

        $this->entityManager->persist(SupplierOrder::place(self::reference('CMF', new \DateTimeImmutable('-3 days')), $textile, new \DateTimeImmutable('-3 days'), array_map(
            static fn (string $size): PurchasedItem => new PurchasedItem($tshirt->sellable($size), 6, Money::cents(6 * 1_050)),
            $tshirt->variants(),
        )));
    }

    /**
     * @param list<Event> $events
     */
    private function soldAtEvents(array $events, Product $bestseller, Product $newcomer, Product $cheap, Product $rare, Product $premium): void
    {
        foreach ([[0, 12], [1, 8], [2, 10]] as [$index, $orders]) {
            $this->sellAlone($events[$index], $bestseller, 5, $orders);
        }
        foreach ([[0, 15], [1, 15], [2, 10]] as [$index, $orders]) {
            $this->sellAlone($events[$index], $cheap, 3, $orders);
        }
        $this->sellAlone($events[2], $newcomer, 2, 4);
        $this->sellAlone($events[0], $rare, 2, 1);
        foreach ([[0, 5], [1, 5], [2, 3]] as [$index, $orders]) {
            $this->sellAlone($events[$index], $premium, 2, $orders);
        }
    }

    private function sellAlone(Event $event, Product $product, int $quantity, int $orders): void
    {
        for ($i = 0; $i < $orders; ++$i) {
            $placedAt = $event->period()->start()->setTime(10 + $i % 8, 7 * $i % 60);
            $item = $product->sellable(null);
            $items = [(new OrderedItem($item, $quantity))->costing($this->stockOf($product, null)->withdraw($quantity, $item->buyingPrice))];
            $order = $this->persisted(Order::place(self::reference('CMD', $placedAt), $event->workspace(), new EventReference($event->id(), $event->name(), $event->period()), $placedAt, new Basket($items), $this->market->id(), []));
            $this->packInto($order, 'Petite', false);
        }
    }

    private function receive(Product $product, ?string $variant, int $quantity, \DateTimeImmutable $at, ?int $unitCost = null): void
    {
        $unitCost ??= $product->buyingPrice()->amount();
        $this->stockOf($product, $variant)->receive($quantity, Money::cents($unitCost * $quantity), LotOrigin::Purchase, $at);
        $product->bought(Money::cents($unitCost));
    }

    private function stockOf(Product $product, ?string $variant): StockItem
    {
        $key = $product->reference().'|'.$variant;
        if (!isset($this->stock[$key])) {
            $this->stock[$key] = StockItem::open($product, $variant);
            $this->entityManager->persist($this->stock[$key]);
        }

        return $this->stock[$key];
    }

    /**
     * @param list<Product>      $catalogue
     * @param list<DiscountRule> $rules
     */
    private function sellDuring(Event $event, array $catalogue, array $rules, int $orderCount): void
    {
        $days = (int) $event->period()->start()->diff($event->period()->end())->days;

        for ($i = 0; $i < $orderCount; ++$i) {
            $placedAt = $event->period()->start()
                ->modify(\sprintf('+%d days', faker()->numberBetween(0, $days)))
                ->setTime(faker()->numberBetween(10, 18), faker()->numberBetween(0, 59));

            $items = [];
            foreach (faker()->randomElements($catalogue, faker()->numberBetween(1, 3)) as $product) {
                if (!$product instanceof Product) {
                    continue;
                }
                $variant = $product->hasVariants() ? $product->variants()[faker()->numberBetween(0, \count($product->variants()) - 1)] : null;
                $quantity = str_starts_with($product->reference(), 'STI') ? faker()->numberBetween(1, 5) : 1;
                $item = $product->sellable($variant);
                $items[] = (new OrderedItem($item, $quantity))->costing($this->stockOf($product, $variant)->withdraw($quantity, $item->buyingPrice));
            }

            $basket = array_values(array_filter(array_map(static fn (OrderedItem $ordered): ?BasketLine => BasketLine::of($ordered->item, $ordered->quantity), $items)));
            $order = $this->persisted(Order::place(self::reference('CMD', $placedAt), $event->workspace(), new EventReference($event->id(), $event->name(), $event->period()), $placedAt, new Basket($items, $this->discountCalculator->calculate($basket, $rules, $placedAt)), $this->market->id(), []));
            $printed = array_filter($items, static fn (OrderedItem $ordered): bool => \in_array($ordered->item->variant, ['A5', 'A4', 'A3'], true));
            $this->packInto($order, [] === $printed ? 'Petite' : 'Grande', false);
        }
    }

    private static function reference(string $prefix, \DateTimeImmutable $at): string
    {
        return \sprintf('%s-%s-%s', $prefix, $at->format('Ymd'), substr((string) new Ulid(), -6));
    }
}
