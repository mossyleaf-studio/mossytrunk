<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Presentation\Api;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CommissionWorkApiTest extends WebTestCase
{
    use SignsInClient;

    public function testTheWorkOfACommissionIsPreviewedSavedTickedAndRemoved(): void
    {
        $client = self::signedInClient('Atelier');
        $client->jsonRequest('POST', '/api/customers', ['kind' => 'private', 'name' => 'Camille']);
        $customer = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', '/api/commissions', ['customerId' => $customer, 'title' => 'Portrait', 'date' => '2026-01-05', 'lines' => [['name' => 'Portrait', 'quantity' => 1, 'unitPrice' => 100]]]);
        $url = '/api/commissions/'.Json::string(self::body($client), 'id').'/work';
        $work = ['days' => 3, 'margin' => 40, 'startDay' => '2099-06-02'];

        $client->jsonRequest('POST', "$url/preview", $work);
        self::assertResponseIsSuccessful();
        self::assertSame([4, []], [Json::int(self::body($client), 'plannedDays'), Json::array(self::body($client), 'moved')]);
        $client->jsonRequest('GET', $url);
        self::assertNull(Json::at(self::body($client), 'plan'));

        $client->jsonRequest('PUT', $url, ['days' => 1.3] + $work);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('PUT', $url, $work + ['deliveryDay' => '2099-06-03']);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('PUT', "$url/done", ['done' => true]);
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', $url);
        self::assertSame([3, 40, true, '2099-06-03'], [Json::at(self::body($client), 'plan', 'days'), Json::at(self::body($client), 'plan', 'margin'), Json::at(self::body($client), 'plan', 'done'), Json::at(self::body($client), 'plan', 'deliveryDay')]);

        $client->loginUser(SecurityUser::fromUser(self::createMember('Autre atelier')));
        foreach ([['GET', $url, []], ['PUT', $url, $work], ['DELETE', $url, []]] as [$method, $path, $body]) {
            $client->jsonRequest($method, $path, $body);
            self::assertResponseStatusCodeSame(404);
        }

        $client->loginUser(SecurityUser::fromUser(self::createMember('Atelier')));
        $client->jsonRequest('DELETE', $url);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', $url);
        self::assertNull(Json::at(self::body($client), 'plan'));
    }

    /**
     * @return array<mixed>
     */
    private static function body(KernelBrowser $client): array
    {
        return Json::decode((string) $client->getResponse()->getContent());
    }
}
