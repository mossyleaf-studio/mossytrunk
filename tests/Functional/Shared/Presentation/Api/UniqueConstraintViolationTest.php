<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Ulid;

final class UniqueConstraintViolationTest extends WebTestCase
{
    use SignsInClient;

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function languages(): iterable
    {
        yield 'French' => ['fr', 'Conflit', 'Un fournisseur portant ce nom existe déjà.'];
        yield 'English' => ['en', 'Conflict', 'A supplier with this name already exists.'];
    }

    #[DataProvider('languages')]
    public function testADuplicateInsertAnswersA409WithATranslatedDetail(string $language, string $title, string $detail): void
    {
        $client = self::signedInClient();
        $this->competeForSupplierName($client, 'Imprimerie');

        $client->jsonRequest('POST', '/api/suppliers', ['name' => 'Imprimerie'], ['HTTP_ACCEPT_LANGUAGE' => $language]);

        self::assertResponseStatusCodeSame(409);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $problem = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame(['title' => $title, 'status' => 409, 'detail' => $detail], $problem);
        self::assertSame(0, self::getContainer()->get(Connection::class)->fetchOne("SELECT COUNT(*) FROM supplier WHERE name = 'Imprimerie'"));
    }

    public function testNoDatabaseTextReachesTheResponse(): void
    {
        $client = self::signedInClient();
        $this->competeForSupplierName($client, 'Imprimerie');

        $client->jsonRequest('POST', '/api/suppliers', ['name' => 'Imprimerie'], ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        $body = strtolower((string) $client->getResponse()->getContent());
        foreach (['duplicate', 'sqlstate', 'supplier_workspace_name', 'violates', 'insert'] as $leak) {
            self::assertStringNotContainsString($leak, $body);
        }
    }

    public function testAViolationRaisedWhenTheResponseIsCommittedAlsoAnswers409(): void
    {
        $client = self::signedInClient();
        $this->failOnResponse($client, $this->violation('supplier_workspace_name'));

        $client->jsonRequest('GET', '/api/suppliers', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('A supplier with this name already exists.', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }

    public function testAViolationWrappedInAnotherExceptionStillAnswers409(): void
    {
        $client = self::signedInClient();
        $this->failOnResponse($client, new \RuntimeException('flush failed', 0, $this->violation('supplier_workspace_name')));

        $client->jsonRequest('GET', '/api/suppliers', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        self::assertResponseStatusCodeSame(409);
    }

    public function testAConstraintWithoutAMessageFallsBackToTheGenericDetail(): void
    {
        $client = self::signedInClient();
        $this->failOnResponse($client, $this->violation('unknown_constraint'));

        $client->jsonRequest('GET', '/api/suppliers', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('This item already exists: reload the page and try again.', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }

    private function violation(string $constraint): UniqueConstraintViolationException
    {
        $driver = new class(\sprintf('duplicate key value violates unique constraint "%s"', $constraint), '23505') extends AbstractException {
        };

        return new UniqueConstraintViolationException($driver, null);
    }

    private function failOnResponse(KernelBrowser $client, \Throwable $failure): void
    {
        $client->disableReboot();
        self::getContainer()->get(EventDispatcherInterface::class)->addListener(
            KernelEvents::RESPONSE,
            static function (ResponseEvent $event) use ($failure): void {
                throw $failure;
            },
            -10,
        );
    }

    private function competeForSupplierName(KernelBrowser $client, string $name): void
    {
        $client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        $workspace = $connection->fetchOne("SELECT id FROM workspace WHERE name = 'Atelier'");
        self::getContainer()->get(EntityManagerInterface::class)->getEventManager()->addEventListener(Events::onFlush, new class($connection, $workspace, $name) {
            private bool $raced = false;

            public function __construct(private readonly Connection $connection, private readonly mixed $workspace, private readonly string $name)
            {
            }

            public function onFlush(OnFlushEventArgs $args): void
            {
                if ($this->raced) {
                    return;
                }
                $this->raced = true;
                $this->connection->executeStatement('INSERT INTO supplier (id, workspace_id, name) VALUES (?, ?, ?)', [(new Ulid())->toRfc4122(), $this->workspace, $this->name]);
            }
        });
    }
}
