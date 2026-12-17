<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Identity\Domain\WorkspaceRepository;
use App\Integration\Application\CompleteAuthorization\CompleteAuthorizationHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ServiceCredentials;
use App\Integration\Domain\ServiceConnection;
use App\Integration\Infrastructure\Connector\Etsy\EtsyHttp;
use App\Integration\Infrastructure\Connector\Etsy\EtsyShopApi;
use App\Integration\Infrastructure\Connector\Etsy\ShowEtsyReceiptCommand;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\ExternalSales;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ShowEtsyReceiptCommandTest extends KernelTestCase
{
    use ActsAsUser;

    public function testPrintsTheReceiptItsPaymentsItsLedgerEntriesAndTheFee(): void
    {
        self::actAsMemberOf('Atelier');
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']);
        self::getContainer()->get(CompleteAuthorizationHandler::class)('etsy', 'code', 'verifier', 'https://app.test/settings/etsy/callback');
        $requested = [];
        $responses = [
            new JsonMockResponse(['receipt_id' => 3_100_000_001, 'status' => 'Completed', 'create_timestamp' => 1_893_456_000, 'transactions' => [['transaction_id' => 11, 'title' => 'Sticker Mousse']]]),
            new JsonMockResponse(['count' => 1, 'results' => [['payment_id' => 91, 'receipt_id' => 3_100_000_001, 'amount_fees' => ['amount' => 46]]]]),
            new JsonMockResponse(['results' => [
                ['entry_id' => 1, 'ledger_type' => 'transaction', 'reference_type' => 'transaction', 'reference_id' => '11', 'amount' => -26],
                ['entry_id' => 2, 'ledger_type' => 'PAYMENT_PROCESSING_FEE', 'reference_type' => 'payment', 'reference_id' => '91', 'amount' => -46],
                ['entry_id' => 3, 'ledger_type' => 'transaction', 'reference_type' => 'transaction', 'reference_id' => '99', 'amount' => -500],
            ]]),
        ];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requested, &$responses): MockResponse {
            $requested[] = $url;

            return array_shift($responses) ?? throw new \LogicException('Unexpected Etsy request.');
        }, 'https://api.etsy.com');
        $output = new BufferedOutput();

        $status = $this->command($client, new MockClock('@'.(1_893_456_000 + 86_400)))(new SymfonyStyle(new ArrayInput([]), $output), 'ETSY-3100000001', 'Atelier');

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringEndsWith('/shops/12345678/receipts/3100000001', $requested[0]);
        self::assertStringEndsWith('/shops/12345678/receipts/3100000001/payments', $requested[1]);
        $printed = $output->fetch();
        self::assertStringContainsString('"title": "Sticker Mousse"', $printed);
        self::assertStringContainsString('"amount_fees"', $printed);
        self::assertStringContainsString('"PAYMENT_PROCESSING_FEE"', $printed);
        self::assertStringNotContainsString('"reference_id": "99"', $printed);
        self::assertStringContainsString('"fee_cents": 72', $printed);
    }

    public function testRenewsAnExpiredTokenWithoutASignedInUser(): void
    {
        self::actAsMemberOf('Atelier');
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']);
        self::getContainer()->get(CompleteAuthorizationHandler::class)('etsy', 'code', 'verifier', 'https://app.test/settings/etsy/callback');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getRepository(ServiceConnection::class)->findOneBy(['service' => 'etsy']);
        self::assertInstanceOf(ServiceConnection::class, $connection);
        $connection->renewToken(new \DateTimeImmutable('-1 hour'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $tokens = self::getContainer()->get('security.token_storage');
        $tokens->setToken(null);
        $responses = [
            new JsonMockResponse(['receipt_id' => 3_100_000_001, 'create_timestamp' => 1_893_456_000]),
            new JsonMockResponse(['count' => 0, 'results' => []]),
            new JsonMockResponse(['results' => []]),
        ];
        $client = new MockHttpClient(static function () use (&$responses): MockResponse {
            return array_shift($responses) ?? throw new \LogicException('Unexpected Etsy request.');
        }, 'https://api.etsy.com');

        $status = $this->command($client, new MockClock('@'.(1_893_456_000 + 86_400)))(new SymfonyStyle(new ArrayInput([]), new BufferedOutput()), '3100000001', 'Atelier');

        self::assertSame(Command::SUCCESS, $status);
        self::assertGreaterThan(new \DateTimeImmutable(), $connection->tokenExpiresAt());
    }

    public function testRefusesAWorkspaceWithoutEtsy(): void
    {
        self::actAsMemberOf('Atelier');
        $output = new BufferedOutput();

        self::assertSame(Command::FAILURE, $this->command(new MockHttpClient(), new MockClock())(new SymfonyStyle(new ArrayInput([]), $output), '1', 'Atelier'));
        self::assertStringContainsString('Etsy is not added', $output->fetch());
    }

    private function command(MockHttpClient $client, ClockInterface $clock): ShowEtsyReceiptCommand
    {
        return new ShowEtsyReceiptCommand(
            self::getContainer()->get(WorkspaceRepository::class),
            self::getContainer()->get(EntityManagerInterface::class),
            self::getContainer()->get(ServiceCredentials::class),
            new EtsyShopApi(new EtsyHttp($client, $clock), $clock),
            self::getContainer()->get('security.token_storage'),
        );
    }
}
