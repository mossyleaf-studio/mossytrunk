<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Presentation\Web;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ConfigureConnection\ConnectionSettings;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Domain\ServiceConnection;
use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Tests\Support\SeesWorkspaceLock;
use App\Tests\Support\SignsInClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ServiceAuthorizationTest extends WebTestCase
{
    use SeesWorkspaceLock;
    use SignsInClient;

    public function testConnectingGoesThroughEtsyAndBackToTheSettings(): void
    {
        $client = self::signedInClient();
        self::addEtsy($client);

        $client->request('GET', '/settings/etsy/connect');
        $authorization = (string) $client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('http://localhost/settings/etsy/callback?code=fake-code&state=', $authorization);

        $client->request('GET', $authorization);
        self::assertResponseRedirects('/settings?service=etsy&connection=connected');
    }

    public function testTheCallbackHoldsTheWorkspaceWhileItSavesTheTokens(): void
    {
        $client = self::createClient();
        $member = self::actAsMemberOf();
        self::getContainer()->get(AddConnectionHandler::class)(new ConnectionSettings('etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']));
        $client->loginUser(SecurityUser::fromUser($member));
        $client->request('GET', '/settings/etsy/connect');
        $workspace = $member->workspace()->id()->toRfc4122();
        self::assertTrue(self::anotherSessionCanTake($workspace));

        $client->request('GET', (string) $client->getResponse()->headers->get('Location'));

        self::assertFalse(self::anotherSessionCanTake($workspace));
    }

    public function testAFailedCodeExchangeSavesNothing(): void
    {
        $client = self::createClient();
        $member = self::actAsMemberOf();
        self::getContainer()->get(AddConnectionHandler::class)(new ConnectionSettings('etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']));
        $client->loginUser(SecurityUser::fromUser($member));
        $client->request('GET', '/settings/etsy/connect');
        $authorization = (string) $client->getResponse()->headers->get('Location');
        $client->disableReboot();
        self::getContainer()->get(FakeEtsyGateway::class)->willFailExchange(new ServiceUnreachable('Etsy', 'api.etsy.com'));

        $client->request('GET', $authorization);

        self::assertResponseRedirects('/settings?service=etsy&connection=error');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getRepository(ServiceConnection::class)->findOneBy(['workspace' => $member->workspace(), 'service' => 'etsy']);
        self::assertInstanceOf(ServiceConnection::class, $connection);
        self::assertFalse($connection->isAuthorized());
        self::assertTrue(self::anotherSessionCanTake($member->workspace()->id()->toRfc4122()));
    }

    public function testWithoutEtsyAddedTheConnectionIsUnavailable(): void
    {
        $client = self::signedInClient();

        $client->request('GET', '/settings/etsy/connect');

        self::assertResponseRedirects('/settings?service=etsy&connection=unavailable');
    }

    public function testAServiceWithoutAuthorizationCannotBeConnected(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/services', ['service' => 'sumup', 'fields' => ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']]);

        $client->request('GET', '/settings/sumup/connect');

        self::assertResponseRedirects('/settings?service=sumup&connection=unavailable');
    }

    public function testACallbackWithAnotherStateIsRefused(): void
    {
        $client = self::signedInClient();
        self::addEtsy($client);
        $client->request('GET', '/settings/etsy/connect');

        $client->request('GET', '/settings/etsy/callback?code=fake-code&state=forged');

        self::assertResponseRedirects('/settings?service=etsy&connection=refused');
    }

    private static function addEtsy(KernelBrowser $client): void
    {
        $client->jsonRequest('POST', '/api/services', ['service' => 'etsy', 'fields' => ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']]);
        self::assertResponseStatusCodeSame(201);
    }
}
