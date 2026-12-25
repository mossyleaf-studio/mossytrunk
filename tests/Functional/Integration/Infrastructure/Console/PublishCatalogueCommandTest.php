<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Console;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Identity\Infrastructure\Console\ConsoleSignIn;
use App\Integration\Application\CataloguePublication;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\Connectors;
use App\Integration\Application\Exception\PublicationInProgress;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Application\PublicationLock;
use App\Integration\Application\PublishCatalogue\PublishCatalogueHandler;
use App\Integration\Application\UnreadableSale;
use App\Integration\Domain\SalesContext;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Integration\Infrastructure\Console\PublishCatalogueCommand;
use App\Integration\Infrastructure\Persistence\Doctrine\DbalPublicationLock;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Order;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Money;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\ExternalSales;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

final class PublishCatalogueCommandTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private BufferedOutput $output;

    private TestHandler $logs;

    private string $sticker;

    protected function setUp(): void
    {
        self::actAsMemberOf('Atelier');
        $categories = self::getContainer()->get(CreateCategoryHandler::class);
        $this->sticker = self::createProduct('Mousse', 400, categoryId: (string) $categories('Sticker')->id(), reference: 'WEB-STICKER');
        self::getContainer()->get(RestockHandler::class)(new Restock($this->sticker, null, 12, 1_200));
        $logger = self::getContainer()->get('monolog.logger');
        $this->logs = new TestHandler();
        $logger->pushHandler($this->logs);
        $this->output = new BufferedOutput();
    }

    public function testAStallSaleLowersTheStockSentByTheNextRun(): void
    {
        $this->connect();
        $this->gateway()->willReturn([]);

        self::assertSame(Command::SUCCESS, $this->publish());
        self::assertSame([12], $this->stockSent());

        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lille', new \DateTimeImmutable('2030-02-04'), new \DateTimeImmutable('2030-02-04')));
        self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-02-04 10:30'), [new RequestedLine($this->sticker, null, 3)]));

        self::assertSame(Command::SUCCESS, $this->publish());
        self::assertSame([9], $this->stockSent());
        self::assertSame([], $this->logs->getRecords());
    }

    public function testTheOrdersOfTheSiteAreImportedBeforeTheCatalogueIsSent(): void
    {
        $this->connect();
        $this->gateway()->willReturn([self::sale('ML-1', 'WEB-STICKER', 2)]);

        self::assertSame(Command::SUCCESS, $this->publish());

        self::assertSame([10], $this->stockSent());
        self::assertStringContainsString('1 orders', $this->output->fetch());
    }

    /**
     * @return iterable<string, array{SalesContext, list<ExternalSale|UnreadableSale>, list<string>}>
     */
    public static function ordersLeftOut(): iterable
    {
        yield 'waiting for an item' => [SalesContext::Online, [self::sale('ML-1', 'UNKNOWN', 1)], ['ML-1']];
        yield 'unreadable' => [SalesContext::Online, [new UnreadableSale('ML-1')], ['ML-1']];
        yield 'without an event' => [SalesContext::AtEvent, [self::sale('ML-1', 'WEB-STICKER', 1), self::sale('ML-2', 'WEB-STICKER', 1)], ['ML-1', 'ML-2']];
    }

    /**
     * @param list<ExternalSale|UnreadableSale> $orders
     * @param list<string>                      $leftOut
     */
    #[DataProvider('ordersLeftOut')]
    public function testAnOrderLeftToImportIsNamedToTheSiteAndReported(SalesContext $context, array $orders, array $leftOut): void
    {
        $this->connect(salesContext: $context);
        $this->gateway()->willReturn($orders);

        self::assertSame(Command::SUCCESS, $this->publish());

        self::assertSame($leftOut, $this->gateway()->leftOut());
        self::assertSame([12], $this->stockSent());
        self::assertStringContainsString(implode(', ', $leftOut), $this->output->fetch());
        self::assertSame([], $this->logs->getRecords());
    }

    public function testNothingIsPublishedWhileAnOrderCannotBeNamed(): void
    {
        $this->connect();
        $this->gateway()->willReturn([self::sale('ML-1', 'WEB-STICKER', 2), new UnreadableSale('')]);

        self::assertSame(Command::FAILURE, $this->publish());

        self::assertSame([], $this->gateway()->published());
        self::assertSame(1, self::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->count(['source' => 'website']), 'the orders that could be imported stay');
        $this->assertLogged('1 commande de Site web');
        $this->assertLockIsFree();
    }

    public function testARunThatFindsAPublicationInProgressStopsWithoutFailing(): void
    {
        $this->connect();
        $other = $this->otherConnection();
        $held = new DbalPublicationLock($other, self::getContainer()->get(WorkspaceContext::class));
        self::assertTrue($held->acquire('website'));

        self::assertSame(Command::SUCCESS, $this->publish());

        self::assertStringContainsString('déjà en cours', $this->output->fetch());
        self::assertSame(0, $this->gateway()->calls());
        self::assertSame([], $this->logs->getRecords());
        DomainExceptions::assertThrown(new PublicationInProgress('Site web'), static fn (): array => self::getContainer()->get(CataloguePublication::class)('website'));

        $held->release('website');
        $this->gateway()->willReturn([]);
        self::assertSame(Command::SUCCESS, $this->publish());
        $other->close();
    }

    /**
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function refusals(): iterable
    {
        yield 'unknown workspace' => ['website', 'Nowhere', Command::INVALID, 'no workspace of that name'];
        yield 'service that is not added' => ['website', 'Atelier', Command::FAILURE, "Site web n'est pas ajouté"];
        yield 'service without a catalogue' => ['sumup', 'Atelier', Command::FAILURE, 'ne reçoit pas le catalogue'];
        yield 'unknown service' => ['nope', 'Atelier', Command::FAILURE, 'Service inconnu'];
    }

    #[DataProvider('refusals')]
    public function testARefusalIsLoggedAndNothingIsSent(string $service, string $workspace, int $exitCode, string $reason): void
    {
        self::assertSame($exitCode, $this->publish($service, $workspace));

        self::assertSame(0, $this->gateway()->calls());
        $this->assertLogged($reason);
    }

    public function testAFailureOfTheServiceIsLoggedAndReleasesTheLock(): void
    {
        $this->connect('https://'.FakeWebsiteGateway::UNREACHABLE_HOST);

        self::assertSame(Command::FAILURE, $this->publish());

        $this->assertLogged(FakeWebsiteGateway::UNREACHABLE_HOST);
        $this->assertLockIsFree();
    }

    public function testAnUnexpectedFailureIsLoggedWithItsException(): void
    {
        $failure = new \RuntimeException('boom');
        $container = self::getContainer();
        $lock = self::createStub(PublicationLock::class);
        $lock->method('acquire')->willThrowException($failure);
        $command = new PublishCatalogueCommand(
            $container->get(ConsoleSignIn::class),
            new CataloguePublication($container->get(Connectors::class), $container->get(ImportSalesHandler::class), $container->get(PublishCatalogueHandler::class), $lock),
            $container->get(TranslatorInterface::class),
            $container->get('monolog.logger'),
        );

        self::assertSame(Command::FAILURE, $command(new SymfonyStyle(new ArrayInput([]), $this->output), 'website', 'Atelier'));

        $this->assertLogged(\RuntimeException::class);
        self::assertSame($failure, $this->logs->getRecords()[0]->context['exception'] ?? null);
    }

    public function testARefusedOrderIsNamedWithItsReasonAndTheCatalogueIsStillPublished(): void
    {
        $this->connect(salesContext: SalesContext::Online);
        $line = ExternalSales::listing('WEB-STICKER', 'Mousse', 400, 1, sku: 'WEB-STICKER');
        $this->gateway()->willReturn([new ExternalSale('ML-BAD', 'ML-BAD', new \DateTimeImmutable('2030-02-03 10:00'), [$line], Money::cents(400), Money::cents(-1))]);

        self::assertSame(Command::SUCCESS, $this->publish());

        self::assertSame(['ML-BAD'], $this->gateway()->leftOut());
        self::assertSame([12], $this->stockSent());
        self::assertStringContainsString('ML-BAD (2030-02-03) refused:', $this->output->fetch());
    }

    private static function sale(string $reference, string $sku, int $quantity): ExternalSale
    {
        return ExternalSales::website($reference, new \DateTimeImmutable('2030-02-03T10:00:00+01:00'), [ExternalSales::listing($sku, 'Article '.$sku, 400, $quantity, sku: $sku)]);
    }

    private function connect(string $address = 'https://shop.example', ?SalesContext $salesContext = null): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'website', ['address' => $address, 'token' => 'integration-token-0123456789abcdef'], $salesContext);
    }

    private function publish(string $service = 'website', string $workspace = 'Atelier'): int
    {
        return self::getContainer()->get(PublishCatalogueCommand::class)(new SymfonyStyle(new ArrayInput([]), $this->output), $service, $workspace);
    }

    private function gateway(): FakeWebsiteGateway
    {
        return self::getContainer()->get(FakeWebsiteGateway::class);
    }

    /**
     * @return list<int>
     */
    private function stockSent(): array
    {
        $sent = [];
        foreach ($this->gateway()->published() as $product) {
            foreach ($product->items as $item) {
                $sent[] = $item->available;
            }
        }

        return $sent;
    }

    private function assertLogged(string $text): void
    {
        self::assertTrue($this->logs->hasRecordThatContains($text, Level::Error), 'no error logged containing: '.$text);
    }

    private function assertLockIsFree(): void
    {
        $other = $this->otherConnection();
        self::assertTrue((new DbalPublicationLock($other, self::getContainer()->get(WorkspaceContext::class)))->acquire('website'));
        $other->close();
    }

    private function otherConnection(): Connection
    {
        $url = $_SERVER['DATABASE_URL'] ?? '';
        self::assertIsString($url);

        return DriverManager::getConnection([...(new DsnParser(['postgresql' => 'pdo_pgsql']))->parse($url), 'dbname' => (string) self::getContainer()->get(Connection::class)->getDatabase()]);
    }
}
