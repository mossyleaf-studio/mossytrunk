<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

final class MissingFieldApiTest extends WebTestCase
{
    use SignsInClient;

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('missingFields')]
    public function testAMissingFieldIsRefusedWithItsMessage(string $method, string $url, array $payload, string $path, string $message): void
    {
        $client = self::signedInClient();

        $client->jsonRequest($method, str_replace('{ulid}', (string) new Ulid(), $url), $payload);

        self::assertResponseStatusCodeSame(422);
        $violations = Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations');
        self::assertContains([$path, $message], array_map(
            static fn (mixed $violation): array => [Json::at($violation, 'propertyPath'), Json::at($violation, 'title')],
            $violations,
        ));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string, string}>
     */
    public static function missingFields(): iterable
    {
        $ulid = (string) new Ulid();

        yield 'change reference format' => ['PUT', '/api/references/formats/product', [], 'template', 'The reference template is required.'];
        yield 'choose periodicity' => ['PUT', '/api/accounting/urssaf/periodicity', [], 'periodicity', 'Unknown frequency.'];
        yield 'work on collection' => ['PUT', '/api/design-collections/{ulid}/current', [], 'current', 'Say whether you are working on it.'];
        yield 'work on design' => ['PUT', '/api/designs/{ulid}/current', [], 'current', 'Say whether you are working on it.'];
        yield 'tick adaptation' => ['PUT', '/api/designs/{ulid}/declinations/{ulid}/adaptations', ['adaptation' => 'Crop'], 'done', 'Say whether the adaptation is done.'];
        yield 'decline design' => ['POST', '/api/designs/{ulid}/declinations', [], 'gabaritId', 'Choose a template.'];
        yield 'design product' => ['POST', '/api/products/{ulid}/design', [], 'gabaritId', 'Choose a template.'];
        yield 'attach product to design' => ['POST', '/api/products/{ulid}/attach-design', ['gabaritId' => $ulid], 'designId', 'Choose a design.'];
        yield 'create customer' => ['POST', '/api/customers', ['kind' => 'private'], 'name', 'The name is required.'];
        yield 'create commission' => ['POST', '/api/commissions', [], 'title', 'The title is required.'];
        yield 'pay commission' => ['POST', '/api/commissions/{ulid}/payment', [], 'paidOn', 'The date is required.'];
        yield 'add connection' => ['POST', '/api/services', [], 'service', 'Choose a service.'];
    }

    public function testAStringIsNeverTakenForABoolean(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('PUT', '/api/designs/'.new Ulid().'/current', ['current' => 'false']);

        self::assertResponseStatusCodeSame(422);
        $violations = Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations');
        self::assertSame('current', Json::at($violations, 0, 'propertyPath'));
    }
}
