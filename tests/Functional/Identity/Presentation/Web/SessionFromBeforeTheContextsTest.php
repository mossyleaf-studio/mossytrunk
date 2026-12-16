<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Presentation\Web;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Tests\Support\SignsInClient;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SessionFromBeforeTheContextsTest extends WebTestCase
{
    use SignsInClient;

    #[Test]
    public function aSessionNamingTheOldUserClassSignsTheUserOutWithoutAnError(): void
    {
        $client = self::signedInClient();
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId((string) $client->getCookieJar()->get($session->getName())?->getValue());
        $session->start();
        $token = $session->get('_security_main');
        self::assertIsString($token);
        $old = 'App\\Infrastructure\\Security\\SecurityUser';
        $new = SecurityUser::class;
        $session->set('_security_main', str_replace(\sprintf('O:%d:"%s"', \strlen($new), $new), \sprintf('O:%d:"%s"', \strlen($old), $old), $token));
        $session->save();

        $client->request('GET', '/api/products');

        self::assertResponseStatusCodeSame(401);
    }
}
