<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Integration\Presentation\Api\ImportSalesController;
use App\Shared\Application\Transaction;
use App\Shared\Infrastructure\Persistence\Doctrine\RequestTransaction;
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
        $this->listener = new RequestTransaction($this->connection, $container->get(Transaction::class), $container->get(ManagerRegistry::class));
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
            public function commit(): void
            {
                throw new \RuntimeException('flush failed');
            }
        };
        $listener = new RequestTransaction($this->connection, $failing, self::getContainer()->get(ManagerRegistry::class));
        $request = Request::create('/api/anything', 'POST');
        $listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));
        $this->connection->executeStatement('UPDATE app_user SET email = ? WHERE id = ?', ['changed@mossytrunk.test', $this->member->id()->toRfc4122()]);

        try {
            $listener->commit(new ResponseEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));
            self::fail('The commit failure should reach the kernel.');
        } catch (\RuntimeException) {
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

    public function testARouteThatManagesItsOwnTransactionOpensNone(): void
    {
        $request = Request::create('/api/services/etsy/import', 'POST');
        $request->attributes->set('_controller', ImportSalesController::class);

        $this->listener->begin(new RequestEvent($this->httpKernel, $request, HttpKernelInterface::MAIN_REQUEST));

        self::assertFalse($this->connection->isTransactionActive());
    }

    private function write(): void
    {
        $this->connection->executeStatement('UPDATE app_user SET email = ? WHERE id = ?', ['changed@mossytrunk.test', $this->member->id()->toRfc4122()]);
        $this->entityManager->persist(Workspace::create('Written in the request', TestMoment::get()));
        self::getContainer()->get(Transaction::class)->commit();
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
