<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Application\AuthorizingConnector;
use App\Integration\Application\CatalogueExporting;
use App\Integration\Application\CatalogueImporting;
use App\Integration\Application\CataloguePublishing;
use App\Integration\Application\CatalogueReading;
use App\Integration\Application\Connectors;
use App\Integration\Application\Exception\ServiceLacksCapability;
use App\Integration\Application\ReferencePublishing;
use App\Integration\Application\SalesConnector;
use App\Shared\Presentation\Api\DomainExceptionListener;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ConnectorsCapabilityTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, class-string<SalesConnector>, string, string}>
     */
    public static function lacks(): iterable
    {
        yield 'authorizing' => ['sumup', AuthorizingConnector::class, 'SumUp does not connect through authorization.', 'SumUp ne se connecte pas par autorisation.'];
        yield 'exporting' => ['etsy', CatalogueExporting::class, 'Etsy cannot export the catalogue.', 'Etsy ne sait pas exporter le catalogue.'];
        yield 'importing' => ['etsy', CatalogueImporting::class, 'Etsy cannot import a catalogue.', 'Etsy ne sait pas importer de catalogue.'];
        yield 'reading' => ['sumup', CatalogueReading::class, 'SumUp does not provide its catalogue.', 'SumUp ne fournit pas son catalogue.'];
        yield 'publishing references' => ['sumup', ReferencePublishing::class, 'SumUp does not take references.', 'SumUp ne reçoit pas les références.'];
        yield 'publishing catalogue' => ['sumup', CataloguePublishing::class, 'SumUp does not take the catalogue.', 'SumUp ne reçoit pas le catalogue.'];
    }

    /**
     * @param class-string<SalesConnector> $port
     */
    #[DataProvider('lacks')]
    public function testRefusesAServiceWithoutTheCapabilityWithTheSameMessageInBothLanguages(string $service, string $port, string $english, string $french): void
    {
        try {
            self::getContainer()->get(Connectors::class)->capable($service, $port);
            self::fail('a service without the capability was accepted');
        } catch (ServiceLacksCapability $exception) {
            self::assertSame($english, $this->detail($exception, 'en'));
            self::assertSame($french, $this->detail($exception, 'fr'));
            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->statusOf($exception));
        }
    }

    public function testReturnsTheConnectorThatHasTheCapability(): void
    {
        $connector = self::getContainer()->get(Connectors::class)->capable('sumup', CatalogueExporting::class);

        self::assertSame('sumup', $connector->describe()->key);
    }

    private function detail(ServiceLacksCapability $exception, string $locale): string
    {
        $translator = self::getContainer()->get('translator');
        $translator->setLocale($locale);

        $body = json_decode((string) $this->respond($exception)->getContent(), true);
        self::assertIsArray($body);
        self::assertIsString($body['detail']);

        return $body['detail'];
    }

    private function statusOf(ServiceLacksCapability $exception): int
    {
        return $this->respond($exception)->getStatusCode();
    }

    private function respond(ServiceLacksCapability $exception): Response
    {
        $event = new ExceptionEvent(self::$kernel ?? self::bootKernel(), new Request(), HttpKernelInterface::MAIN_REQUEST, $exception);
        self::getContainer()->get(DomainExceptionListener::class)($event);

        return $event->getResponse() ?? throw new \LogicException('no response');
    }
}
