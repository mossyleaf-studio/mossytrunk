<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Api;

use App\Shared\Application\DatabaseProbe;
use App\Shared\Infrastructure\Persistence\Doctrine\RequestTransaction;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Session\Session;

final class HealthTest extends WebTestCase
{
    public function testItAnswersOkSignedOutWithoutSettingACookie(): void
    {
        $client = self::createClient();

        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('', $client->getResponse()->getContent());
        self::assertCount(0, $client->getResponse()->headers->getCookies());
        self::assertFalse($client->getResponse()->headers->has('Set-Cookie'));
        $session = $client->getRequest()->getSession();
        self::assertInstanceOf(Session::class, $session);
        self::assertSame(0, $session->getUsageIndex());
    }

    public function testItAnswersUnavailableWhenTheDatabaseDoesNotAnswer(): void
    {
        $client = self::createClient();
        self::getContainer()->set(DatabaseProbe::class, new class implements DatabaseProbe {
            public function answers(): bool
            {
                return false;
            }
        });

        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(503);
        self::assertSame('', $client->getResponse()->getContent());
        self::assertFalse($client->getResponse()->headers->has('Set-Cookie'));
    }

    public function testItOpensNoRequestTransaction(): void
    {
        $client = self::createClient();

        $client->request('GET', '/health');

        self::assertNull($client->getRequest()->attributes->get(RequestTransaction::OPEN));
    }
}
