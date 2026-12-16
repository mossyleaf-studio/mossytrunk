<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Presentation\Api;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Integration\Application\CompleteAuthorization\CompleteAuthorizationHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ConnectionSecrets;
use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\ExternalSales;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RefreshedTokenKeptTest extends WebTestCase
{
    use ActsAsUser;

    public function testARenewedTokenSurvivesAnImportWhoseRemoteCallFails(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = self::createMember();
        self::actAs($user);
        $container = self::getContainer();
        ExternalSales::connect($container->get(AddConnectionHandler::class), 'etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']);
        $container->get(CompleteAuthorizationHandler::class)('etsy', 'code', 'verifier', 'https://app.test/settings/etsy/callback');
        $container->get(ServiceConnectionRepository::class)->get('etsy')->renewToken(new \DateTimeImmutable('-1 minute'));
        $container->get(EntityManagerInterface::class)->flush();
        $container->get(FakeEtsyGateway::class)->willFailReceipts(new ServiceUnreachable('Etsy', 'api.etsy.com'));
        $client->loginUser(SecurityUser::fromUser($user));

        $client->jsonRequest('POST', '/api/services/etsy/import');

        self::assertFalse($client->getResponse()->isSuccessful());
        $connection = $container->get(ServiceConnectionRepository::class)->get('etsy');
        self::assertGreaterThan(new \DateTimeImmutable('+30 minutes'), $connection->tokenExpiresAt());
        self::assertSame('fake-access-renewed', $container->get(ConnectionSecrets::class)->reveal($connection, 'access_token'));
    }
}
