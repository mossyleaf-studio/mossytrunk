<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Integration\Presentation\Api\ImportSalesController;
use App\Integration\Presentation\Web\ServiceCallbackController;
use App\Order\Presentation\Api\PlaceOrderController;
use App\Shared\Application\Transaction;
use App\Shared\Infrastructure\Persistence\Doctrine\RequestTransaction;
use App\Shared\Infrastructure\Persistence\Doctrine\UnsavedChanges;
use App\Shared\Infrastructure\Persistence\Doctrine\WriteDuringRead;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\TestMoment;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class RequestTransactionTest extends KernelTestCase
{
    use ActsAsUser;

    private Connection $connection;
    private EntityManagerInterface $entityManager;
    private RequestTransaction $listener;
    private User $member;
    private HttpKernelInterface $httpKernel;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $this->httpKernel = $container->get('http_kernel');
        $this->connection = $container->get(Connection::class);
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->member = self::createMember();
        $this->listener = new RequestTransaction($this->connection, $container->get(Transaction::class), $container->get(ManagerRegistry::class), $container->get(UnsavedChanges::class));
    }

    public function testAnExceptionLeavesNothingBehindEvenForFlushesAndRawStatements(): void
    {
        $request = Request::create('/api/anything', 'POST');
        $this->listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));

        $this->write();
        $this->listener->abandon(new ExceptionEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST, new \RuntimeException('boom')));

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame([$this->member->email(), 0], $this->saved());
    }

    public function testASuccessfulRequestCommitsEverythingItWrote(): void
    {
        $request = Request::create('/api/anything', 'POST');
        $this->listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));

        $this->write();
        $this->listener->commit(new ResponseEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response('', Response::HTTP_CREATED)));

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(['changed@mossytrunk.test', 1], $this->saved());
    }

    public function testAnErrorResponseRollsBack(): void
    {
        $request = Request::create('/api/anything', 'POST');
        $this->listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));

        $this->write();
        $this->listener->commit(new ResponseEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response('', Response::HTTP_CONFLICT)));

        self::assertSame([$this->member->email(), 0], $this->saved());
    }

    public function testACommitThatFailsIsRolledBackAndRaised(): void
    {
        $failing = new class implements Transaction {
            public function saveChanges(): void
            {
                throw new \RuntimeException('flush failed');
            }
        };
        $listener = new RequestTransaction($this->connection, $failing, self::getContainer()->get(ManagerRegistry::class), self::getContainer()->get(UnsavedChanges::class));
        $request = Request::create('/api/anything', 'POST');
        $listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));
        $this->connection->executeStatement('UPDATE app_user SET email = ? WHERE id = ?', ['changed@mossytrunk.test', $this->member->id()->toRfc4122()]);

        try {
            $listener->commit(new ResponseEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));
            self::fail('The commit failure should reach the kernel.');
        } catch (\RuntimeException $failure) {
            self::assertSame('flush failed', $failure->getMessage());
        }

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame([$this->member->email(), 0], $this->saved());
    }

    public function testASubRequestOpensNoTransaction(): void
    {
        $request = Request::create('/api/anything');

        $this->listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::SUB_REQUEST));

        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testARouteLoadedWithoutATransactionOpensNone(): void
    {
        $request = Request::create('/health');
        $request->attributes->set('transactional', false);

        $this->listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));

        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testTheRoutesOfControllersManagingTheirOwnTransactionAreLoadedWithoutOne(): void
    {
        $routes = self::getContainer()->get('router')->getRouteCollection();
        $without = [];
        foreach ($routes as $route) {
            $controller = $route->getDefault('_controller');
            if (\is_string($controller) && false === $route->getDefault('transactional')) {
                $without[] = strstr($controller, '::', true) ?: $controller;
            }
        }

        self::assertContains(ImportSalesController::class, $without);
        self::assertContains(ServiceCallbackController::class, $without);
        self::assertNotContains(PlaceOrderController::class, $without);
    }

    public function testAReadThatLeavesAnEntityChangedFailsNamingIt(): void
    {
        $request = Request::create('/api/anything', 'GET');
        $this->listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));
        $this->entityManager->persist(Workspace::create('Written by a read', TestMoment::get()));

        try {
            $this->listener->commit(new ResponseEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));
            self::fail('A read that changes an entity should fail.');
        } catch (WriteDuringRead $failure) {
            self::assertStringContainsString(Workspace::class, $failure->getMessage());
        }

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(0, $this->workspacesNamed('Written by a read'));
    }

    public function testAReadThatChangesNothingCommitsWithoutFlushing(): void
    {
        $failing = new class implements Transaction {
            public function saveChanges(): void
            {
                throw new \LogicException('A read must not flush.');
            }
        };
        $listener = new RequestTransaction($this->connection, $failing, self::getContainer()->get(ManagerRegistry::class), self::getContainer()->get(UnsavedChanges::class));
        $request = Request::create('/api/anything', 'HEAD');
        $listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));

        $listener->commit(new ResponseEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));

        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testAReadThatSavedItsOwnChangesThroughTheTransactionStillCommits(): void
    {
        $request = Request::create('/login/check', 'GET');
        $this->listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));

        $this->write();
        $this->listener->commit(new ResponseEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));

        self::assertSame(['changed@mossytrunk.test', 1], $this->saved());
    }

    private function workspacesNamed(string $name): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM workspace WHERE name = ?', [$name]);

        return \is_numeric($count) ? (int) $count : -1;
    }

    private function write(): void
    {
        $this->connection->executeStatement('UPDATE app_user SET email = ? WHERE id = ?', ['changed@mossytrunk.test', $this->member->id()->toRfc4122()]);
        $this->entityManager->persist(Workspace::create('Written in the request', TestMoment::get()));
        self::getContainer()->get(Transaction::class)->saveChanges();
        self::assertTrue($this->connection->isTransactionActive());
    }

    /**
     * @return array{string, int}
     */
    private function saved(): array
    {
        $email = $this->connection->fetchOne('SELECT email FROM app_user WHERE id = ?', [$this->member->id()->toRfc4122()]);
        $workspaces = $this->connection->fetchOne('SELECT COUNT(*) FROM workspace WHERE name = ?', ['Written in the request']);

        return [\is_string($email) ? $email : '', \is_numeric($workspaces) ? (int) $workspaces : -1];
    }
}
