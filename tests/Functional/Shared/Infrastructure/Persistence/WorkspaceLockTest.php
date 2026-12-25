<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Identity\Domain\User;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Identity\Infrastructure\Security\UserProvider;
use App\Shared\Application\LoadedAggregates;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\DoctrineAtomicChange;
use App\Shared\Infrastructure\Persistence\Doctrine\RequestTransaction;
use App\Shared\Infrastructure\Persistence\Doctrine\RequestWorkspaceLock;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceLock;
use App\Tests\Support\ActsAsUser;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class WorkspaceLockTest extends KernelTestCase
{
    use ActsAsUser;

    private Connection $connection;
    private Connection $other;
    private User $member;
    private WorkspaceLock $lock;
    private HttpKernelInterface $httpKernel;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $this->httpKernel = $container->get('http_kernel');
        $this->connection = $container->get(Connection::class);
        $this->member = self::createMember();
        $params = $this->connection->getParams();
        $this->other = DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => self::param($params, 'host'),
            'port' => (int) self::param($params, 'port'),
            'user' => self::param($params, 'user'),
            'password' => self::param($params, 'password'),
            'dbname' => self::param($params, 'dbname'),
        ]);
        $this->lock = new WorkspaceLock($this->connection, $container->get(WorkspaceContext::class));
    }

    protected function tearDown(): void
    {
        $this->other->close();
        parent::tearDown();
    }

    public function testAWriteRequestHoldsTheWorkspaceUntilItEnds(): void
    {
        $this->listen(Request::create('/api/anything', 'POST'), true);

        self::assertFalse($this->otherCanTakeTheWorkspace());
    }

    public function testAWriteRequestReadsTheSignedInUserAgainOnceItHoldsTheLock(): void
    {
        $this->connection->executeStatement("UPDATE workspace SET name = 'Renommé' WHERE id = ?", [$this->member->workspace()->id()->toRfc4122()]);

        $this->listen(Request::create('/api/anything', 'POST'), true);

        $user = self::getContainer()->get(TokenStorageInterface::class)->getToken()?->getUser();
        self::assertInstanceOf(SecurityUser::class, $user);
        self::assertSame('Renommé', $user->workspaceName);
    }

    public function testAWriteRequestOfAUserMovedToAnotherWorkspaceIsRefused(): void
    {
        $elsewhere = self::createMember('Autre atelier')->workspace()->id()->toRfc4122();
        $this->connection->executeStatement('UPDATE app_user SET workspace_id = ? WHERE id = ?', [$elsewhere, $this->member->id()->toRfc4122()]);

        $this->expectException(UserNotFoundException::class);

        $this->listen(Request::create('/api/anything', 'POST'), true);
    }

    public function testASafeRequestTakesNoLock(): void
    {
        foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
            $this->listen(Request::create('/api/anything', $method), true);
        }

        self::assertTrue($this->otherCanTakeTheWorkspace());
    }

    public function testARouteThatManagesItsOwnTransactionTakesNoLockAround(): void
    {
        $request = Request::create('/api/services/etsy/import', 'POST');
        $request->attributes->set('transactional', false);

        $this->listen($request, false);

        self::assertTrue($this->otherCanTakeTheWorkspace());
    }

    public function testASubRequestTakesNoLock(): void
    {
        $this->listen(Request::create('/api/anything', 'POST'), true, HttpKernelInterface::SUB_REQUEST);

        self::assertTrue($this->otherCanTakeTheWorkspace());
    }

    public function testASignedOutWriteTakesNoLock(): void
    {
        $this->listen(Request::create('/login', 'POST'), true, signedIn: false);

        self::assertTrue($this->otherCanTakeTheWorkspace());
    }

    public function testAnAtomicChangeHoldsTheWorkspaceWhileItWrites(): void
    {
        self::actAs($this->member);
        $atomic = new DoctrineAtomicChange(self::getContainer()->get(EntityManagerInterface::class), $this->lock);

        $held = $atomic->apply(fn (): bool => !$this->otherCanTakeTheWorkspace());

        self::assertTrue($held);
    }

    public function testAWritingCommandHoldsTheWorkspaceOfItsUser(): void
    {
        self::openTransaction();
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:orders:cover-rule-discounts'));

        self::assertSame(0, $tester->execute(['email' => $this->member->email()]));

        self::assertFalse($this->otherCanTakeTheWorkspace());
    }

    public function testAnotherWorkspaceIsNotHeldUp(): void
    {
        $this->listen(Request::create('/api/anything', 'POST'), true);
        $stranger = self::createMember('Autre atelier');

        self::assertTrue($this->otherCanTakeTheWorkspace($stranger));
    }

    /**
     * @param array<mixed> $params
     */
    private static function param(array $params, string $key): string
    {
        $value = $params[$key] ?? '';

        return \is_scalar($value) ? (string) $value : '';
    }

    private function listen(Request $request, bool $open, int $category = HttpKernelInterface::MAIN_REQUEST, bool $signedIn = true): void
    {
        self::actAs($this->member);
        if (!$signedIn) {
            self::getContainer()->get('security.token_storage')->setToken(null);
        }
        $request->attributes->set(RequestTransaction::OPEN, $open);
        $container = self::getContainer();
        $listener = new RequestWorkspaceLock($this->lock, $container->get(TokenStorageInterface::class), $container->get(LoadedAggregates::class), $container->get(UserProvider::class));
        $listener(new RequestEvent($this->httpKernel, $request, $category));
    }

    private function otherCanTakeTheWorkspace(?User $member = null): bool
    {
        $workspace = ($member ?? $this->member)->workspace()->id()->toRfc4122();
        $this->other->beginTransaction();
        $taken = $this->other->fetchOne('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))', [$workspace]);
        $this->other->rollBack();

        return true === $taken || 't' === $taken;
    }
}
