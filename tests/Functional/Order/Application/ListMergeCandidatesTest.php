<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Application;

use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Order\Application\ListMergeCandidates\ListMergeCandidatesHandler;
use App\Order\Domain\EventReference;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\ImportedSale;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderRepository;
use App\Order\Domain\PaymentMethod;
use App\Product\Domain\ProductRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CategoriesApi;
use App\Tests\Support\CountsQueries;
use App\Tests\Support\Json;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

final class ListMergeCandidatesTest extends WebTestCase
{
    use ActsAsUser;
    use CountsQueries;

    private const array REFUNDED = ['status' => 'refunded', 'refunded_at' => '2026-07-11 10:00:00+02'];
    private const array CANCELLED = ['status' => 'cancelled', 'refunded_at' => '2026-07-11 10:00:00+02'];

    private KernelBrowser $client;
    private User $member;
    private string $event;
    private string $product;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->member = self::createMember();
        $this->client->loginUser(SecurityUser::fromUser($this->member));
        $this->event = $this->schedule('Japan Expo', '2026-07-09', '2026-07-12');
        $this->product = $this->post('/api/products', ['name' => 'Zine', 'sellingPrice' => 1_000, 'categoryId' => CategoriesApi::create($this->client)]);
    }

    /**
     * @return iterable<string, array{array<string, ?string>, array<string, ?string>}>
     */
    public static function candidates(): iterable
    {
        yield 'the same event, source and channel' => [[], []];
        yield 'neither has an event' => [['event_id' => null], ['event_id' => null]];
        yield 'neither has a channel' => [['channel_id' => null], ['channel_id' => null]];
    }

    /**
     * @return iterable<string, array{array<string, ?string>, array<string, ?string>}>
     */
    public static function refusals(): iterable
    {
        yield 'it is refunded' => [[], self::REFUNDED];
        yield 'it is cancelled' => [[], self::CANCELLED];
        yield 'the order asked for is refunded' => [self::REFUNDED, []];
        yield 'the order asked for is cancelled' => [self::CANCELLED, []];
        yield 'it is of another event' => [[], ['event_id' => 'another event']];
        yield 'it has no event, the order asked for has one' => [[], ['event_id' => null]];
        yield 'it has an event, the order asked for has none' => [['event_id' => null], []];
        yield 'it is of another source' => [[], ['source' => 'etsy']];
        yield 'it is on another channel' => [[], ['channel_id' => 'another channel']];
        yield 'it has no channel, the order asked for has one' => [[], ['channel_id' => null]];
        yield 'it has a channel, the order asked for has none' => [['channel_id' => null], []];
        yield 'it is of another workspace' => [[], ['workspace_id' => 'another workspace']];
    }

    /**
     * @param array<string, ?string> $asked
     * @param array<string, ?string> $other
     */
    #[DataProvider('candidates')]
    public function testAnOrderLikeTheOneAskedForIsOffered(array $asked, array $other): void
    {
        [$order, $candidate] = [$this->place(), $this->place()];
        $this->change($order, $asked);
        $this->change($candidate, $other);

        self::assertSame([$candidate], $this->candidatesOf($order));
    }

    /**
     * @param array<string, ?string> $asked
     * @param array<string, ?string> $other
     */
    #[DataProvider('refusals')]
    public function testAnOrderThatCannotBeMergedIsNotOffered(array $asked, array $other): void
    {
        [$order, $candidate] = [$this->place(), $this->place()];
        $elsewhere = [
            'another event' => self::uuid($this->schedule('Made in Asia', '2026-08-01', '2026-08-02')),
            'another channel' => self::uuid($this->post('/api/sales-channels', ['name' => 'Cadeaux', 'kind' => 'direct'])),
            'another workspace' => self::createMember('Voisins')->workspace()->id()->toRfc4122(),
        ];
        $resolved = static fn (?string $value): ?string => null === $value ? null : $elsewhere[$value] ?? $value;
        $this->change($order, array_map($resolved, $asked));
        $this->change($candidate, array_map($resolved, $other));

        self::assertSame([], $this->candidatesOf($order));
    }

    public function testAnOrderAloneHasNoCandidateNotEvenItself(): void
    {
        self::assertSame([], $this->candidatesOf($this->place()));
    }

    public function testCandidatesComeLatestFirstThenLastCreatedFirst(): void
    {
        $order = $this->place();
        $latest = $this->place('2026-07-10T16:00');
        $first = $this->place('2026-07-10T15:00');
        $second = $this->place('2026-07-10T15:00');

        self::assertSame([$latest, $second, $first], $this->candidatesOf($order));
    }

    public function testAnUnknownOrderOrOneOfAnotherWorkspaceIsNotFound(): void
    {
        $order = $this->place();
        $this->client->jsonRequest('GET', '/api/orders/'.new Ulid().'/merge-candidates');
        self::assertResponseStatusCodeSame(404);

        $this->client->loginUser(SecurityUser::fromUser(self::createMember('Voisins')));
        $this->client->jsonRequest('GET', "/api/orders/$order/merge-candidates");
        self::assertResponseStatusCodeSame(404);
    }

    public function testNoCandidateIsLoadedAsAnEntityNorQueriedOneByOne(): void
    {
        $order = $this->place();
        $this->place();
        $before = $this->queriesOf($this->client, "/api/orders/$order/merge-candidates");

        $this->place();
        $this->place();
        $this->place();
        self::assertSame($before, $this->queriesOf($this->client, "/api/orders/$order/merge-candidates"));

        self::actAs($this->member);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertCount(4, self::getContainer()->get(ListMergeCandidatesHandler::class)($order));
        $loaded = $entityManager->getUnitOfWork()->getIdentityMap();
        self::assertSame([1, 0, 0], [\count($loaded[Order::class] ?? []), \count($loaded[OrderLine::class] ?? []), \count($loaded[ImportedSale::class] ?? [])]);
    }

    public function testACandidateIsShownAsInTheOrdersList(): void
    {
        self::actAs($this->member);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $workspace = $entityManager->find(Workspace::class, $this->member->workspace()->id());
        self::assertInstanceOf(Workspace::class, $workspace);
        $products = self::getContainer()->get(ProductRepository::class);
        $channel = self::getContainer()->get(SalesChannelRepository::class)->main()->id();
        $event = new EventReference(Ulid::fromString($this->event), 'Japan Expo', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $sale = static fn (string $code, int $charged, SellableItem ...$items): Order => Order::imported($code, $workspace, $event, $channel, array_values(array_map(static fn (SellableItem $item): OrderedItem => new OrderedItem($item, 1), $items)), new ImportedReceipt('sumup', $code, $code, new \DateTimeImmutable('2026-07-10 15:00+02:00'), Money::cents($charged), Money::zero(), PaymentMethod::Card, null, [], 'Remise SumUp', CostLabel::of('Frais')), []);
        $zine = $products->get(Ulid::fromString($this->product))->sellable(null);
        $order = $sale('SU-1', 1_000, $zine);
        $candidate = $sale('SU-2', 1_400, $zine, SellableItem::unknown('Badge', Money::cents(500)));
        $candidate->takeIn($sale('SU-3', 1_000, $zine), []);
        $candidate->annotate('Deux paiements');
        self::getContainer()->get(OrderRepository::class)->add($order);
        self::getContainer()->get(OrderRepository::class)->add($candidate);
        $entityManager->flush();

        $offered = $this->get("/api/orders/{$order->id()}/merge-candidates");
        $listed = array_column($this->get('/api/orders'), null, 'id')[(string) $candidate->id()];

        self::assertSame([$listed], $offered);
        self::assertSame(
            ['SU-2', 'Japan Expo', 'Marchés', 'Deux paiements', 100, 1, 1, ['SU-2', 'SU-3']],
            array_map(static fn (string $field): mixed => Json::at($offered, 0, $field), ['reference', 'eventName', 'channelName', 'note', 'discountTotal', 'unidentifiedLines', 'unknownCosts', 'externalReferences']),
        );
    }

    public function testAForbiddenMergeIsStillRefusedAndLeavesBothOrders(): void
    {
        [$order, $refunded] = [$this->place(), $this->place()];
        $this->change($refunded, self::REFUNDED);
        $before = [$this->get("/api/orders/$order"), $this->get("/api/orders/$refunded")];

        $this->client->jsonRequest('POST', "/api/orders/$order/merge", ['orderId' => $refunded]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, [$this->get("/api/orders/$order"), $this->get("/api/orders/$refunded")]);
    }

    private static function uuid(string $id): string
    {
        return Ulid::fromString($id)->toRfc4122();
    }

    private function schedule(string $name, string $from, string $to): string
    {
        return $this->post('/api/events', ['name' => $name, 'location' => 'Lille', 'startDate' => $from, 'endDate' => $to]);
    }

    private function place(string $at = '2026-07-10T15:30'): string
    {
        return $this->post('/api/orders', ['placedAt' => $at, 'lines' => [['productId' => $this->product, 'variant' => null, 'quantity' => 1]]]);
    }

    /**
     * @param array<string, ?string> $columns
     */
    private function change(string $order, array $columns): void
    {
        if ([] !== $columns) {
            self::getContainer()->get(EntityManagerInterface::class)->getConnection()->update('"order"', $columns, ['id' => self::uuid($order)]);
        }
    }

    /**
     * @return list<string>
     */
    private function candidatesOf(string $order): array
    {
        return array_values(array_map(static fn (mixed $candidate): string => Json::string($candidate, 'id'), $this->get("/api/orders/$order/merge-candidates")));
    }

    /**
     * @return array<mixed>
     */
    private function get(string $url): array
    {
        $this->client->jsonRequest('GET', $url);
        self::assertResponseIsSuccessful();

        return Json::decode((string) $this->client->getResponse()->getContent());
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(string $url, array $body): string
    {
        $this->client->jsonRequest('POST', $url, $body);
        self::assertResponseIsSuccessful();

        return Json::string(Json::decode((string) $this->client->getResponse()->getContent()), 'id');
    }
}
