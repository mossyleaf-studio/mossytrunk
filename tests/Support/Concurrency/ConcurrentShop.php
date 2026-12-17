<?php

declare(strict_types=1);

namespace App\Tests\Support\Concurrency;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Identity\Application\SignIn\SignIn;
use App\Identity\Application\SignIn\SignInHandler;
use App\Identity\Domain\Email;
use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Integration\Application\CompleteAuthorization\CompleteAuthorizationHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ServiceCredentials;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Sales\Domain\SalesChannel;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ExternalSales;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Uid\Ulid;

final readonly class ConcurrentShop
{
    public function __construct(private ConcurrencyKernel $kernel)
    {
    }

    /**
     * @return array{user: string, product: string}
     */
    public function open(): array
    {
        $now = new \DateTimeImmutable('2026-06-01 10:00');
        $workspace = Workspace::create('Atelier', $now);
        $user = User::join('account', Email::of('concurrency@mossytrunk.test'), $workspace, $now);
        $connection = $this->kernel->service(Connection::class);
        $entityManager = $this->kernel->service(EntityManagerInterface::class);
        $connection->beginTransaction();
        $entityManager->persist($workspace);
        $entityManager->persist($user);
        $entityManager->persist(SalesChannel::main($workspace, 'Marchés', $now));
        $entityManager->flush();
        $this->signIn($user);
        $product = (string) ($this->kernel->service(CreateProductHandler::class))(new CreateProduct('Mousse', 400));
        ($this->kernel->service(RestockHandler::class))(new Restock($product, null, 10, 1_000));
        ($this->kernel->service(ScheduleEventHandler::class))(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $connection->commit();

        return ['user' => $user->id()->toRfc4122(), 'product' => $product];
    }

    /**
     * @return array{workspace: string, workspaceId: string, waited: bool}
     */
    public function signInAs(string $accountId, string $name, ?string $workspace = null): array
    {
        $user = ($this->kernel->service(SignInHandler::class))(new SignIn($accountId, $accountId.'@mossytrunk.test', $name, $workspace));

        return ['workspace' => $user->workspace()->name(), 'workspaceId' => $user->workspace()->id()->toRfc4122(), 'waited' => Barrier::$sawWaiter];
    }

    /**
     * @return array{status: int, waited: bool}
     */
    public function order(string $userId, string $productId, int $quantity): array
    {
        $user = $this->user($userId);
        $client = new KernelBrowser($this->kernel);
        $client->disableReboot();
        $client->catchExceptions(false);
        $client->loginUser(SecurityUser::fromUser($user));
        $order = ['placedAt' => '2026-07-10T15:00', 'lines' => [['productId' => $productId, 'variant' => null, 'quantity' => $quantity]]];
        $client->request('POST', '/api/orders', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: json_encode($order, \JSON_THROW_ON_ERROR));

        return ['status' => $client->getResponse()->getStatusCode(), 'waited' => Barrier::$sawWaiter];
    }

    /**
     * @return array<never, never>
     */
    public function connectEtsy(string $userId): array
    {
        $this->signIn($this->user($userId));
        $connection = $this->kernel->service(Connection::class);
        $connection->beginTransaction();
        ExternalSales::connect($this->kernel->service(AddConnectionHandler::class), 'etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']);
        ($this->kernel->service(CompleteAuthorizationHandler::class))('etsy', 'code', 'verifier', 'https://app.test/settings/etsy/callback');
        $this->kernel->service(ServiceConnectionRepository::class)->get('etsy')->renewToken(new \DateTimeImmutable('2020-01-01'));
        $this->kernel->service(EntityManagerInterface::class)->flush();
        $connection->commit();

        return [];
    }

    /**
     * @return array{remoteRefreshes: int, accessToken: string|null}
     */
    public function authorizeEtsy(string $userId): array
    {
        $this->signIn($this->user($userId));
        $credentials = $this->kernel->service(ServiceCredentials::class)->authorized($this->kernel->service(ServiceConnectionRepository::class)->get('etsy'));

        return ['remoteRefreshes' => $this->kernel->service(FakeEtsyGateway::class)->calls(), 'accessToken' => $credentials->accessToken];
    }

    private function user(string $userId): User
    {
        $user = $this->kernel->service(EntityManagerInterface::class)->find(User::class, Ulid::fromString($userId));
        \assert($user instanceof User);

        return $user;
    }

    private function signIn(User $user): void
    {
        $securityUser = SecurityUser::fromUser($user);
        $this->kernel->service(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($securityUser, 'main', $securityUser->getRoles()));
    }
}
