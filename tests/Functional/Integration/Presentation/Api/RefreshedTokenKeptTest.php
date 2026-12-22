<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Presentation\Api;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Integration\Application\CompleteAuthorization\CompleteAuthorizationHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ConnectionSecrets;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Application\ReadCatalogue\ReadCatalogueHandler;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RefreshedTokenKeptTest extends WebTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    public function testARenewedTokenSurvivesAnImportWhoseRemoteCallFails(): void
    {
        $client = $this->clientWithAnExpiredEtsyToken();
        self::getContainer()->get(FakeEtsyGateway::class)->willFailReceipts(new ServiceUnreachable('Etsy', 'api.etsy.com'));

        $client->jsonRequest('POST', '/api/services/etsy/import');

        $this->assertTokenRenewed($client);
    }

    public function testARenewedTokenSurvivesACatalogueReadWhoseRemoteCallFails(): void
    {
        $client = $this->clientWithAnExpiredEtsyToken();
        self::getContainer()->get(FakeEtsyGateway::class)->willFailListings(new ServiceUnreachable('Etsy', 'api.etsy.com'));

        $client->jsonRequest('POST', '/api/services/etsy/catalogue/read');

        $this->assertTokenRenewed($client);
    }

    public function testARenewedTokenSurvivesAReferencePublicationWhoseRemoteCallFails(): void
    {
        $client = $this->clientWithAnExpiredEtsyToken();
        self::getContainer()->get(FakeEtsyGateway::class)->willFailListings(new ServiceUnreachable('Etsy', 'api.etsy.com'));

        $client->jsonRequest('POST', '/api/services/etsy/references');

        $this->assertTokenRenewed($client);
    }

    public function testARenewedTokenSurvivesACataloguePublicationTheWebsiteRefuses(): void
    {
        $client = $this->clientWithAnExpiredEtsyToken();
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'website', ['address' => 'https://'.FakeWebsiteGateway::REFUSING_HOST, 'token' => 'integration-token-0123456789abcdef']);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->jsonRequest('POST', '/api/services/website/catalogue/publish');

        $this->assertTokenRenewed($client);
    }

    private function clientWithAnExpiredEtsyToken(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = self::createMember();
        self::actAs($user);
        $container = self::getContainer();
        $types = $container->get(CreateProductTypeHandler::class);
        self::createProduct('Mousse', 400, typeId: (string) $types('Sticker')->id());
        ExternalSales::connect($container->get(AddConnectionHandler::class), 'etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']);
        $container->get(CompleteAuthorizationHandler::class)('etsy', 'code', 'verifier', 'https://app.test/settings/etsy/callback');
        $container->get(ReadCatalogueHandler::class)('etsy');
        $container->get(ServiceConnectionRepository::class)->get('etsy')->renewToken(new \DateTimeImmutable('-1 minute'));
        $container->get(EntityManagerInterface::class)->flush();
        $client->loginUser(SecurityUser::fromUser($user));

        return $client;
    }

    private function assertTokenRenewed(KernelBrowser $client): void
    {
        self::assertFalse($client->getResponse()->isSuccessful());
        $container = self::getContainer();
        $container->get(EntityManagerInterface::class)->clear();
        $connection = $container->get(ServiceConnectionRepository::class)->get('etsy');
        self::assertGreaterThan(new \DateTimeImmutable('+30 minutes'), $connection->tokenExpiresAt());
        self::assertSame('fake-access-renewed', $container->get(ConnectionSecrets::class)->reveal($connection, 'access_token'));
    }
}
