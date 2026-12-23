<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Presentation\Web;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProductPageChoiceTest extends WebTestCase
{
    use SignsInClient;

    public function testTheNewProductPageIsOffUntilSwitchedOnAndCanBeSwitchedOffAgain(): void
    {
        $client = self::createClient();
        $client->loginUser(SecurityUser::fromUser(self::createMember()));

        foreach ([null, true, false] as $choice) {
            if (null !== $choice) {
                $client->jsonRequest('PUT', '/api/me/product-page', ['newProductPage' => $choice]);
                self::assertResponseStatusCodeSame(204);
            }

            $crawler = $client->request('GET', '/products');

            self::assertSame($choice ?? false, Json::decode($crawler->filter('#app-session')->text())['newProductPage']);
        }
    }

    public function testAChoiceWithoutAValueIsRefused(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('PUT', '/api/me/product-page', []);

        self::assertResponseStatusCodeSame(422);
    }
}
