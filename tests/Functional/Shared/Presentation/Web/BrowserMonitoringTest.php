<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Web;

use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class BrowserMonitoringTest extends WebTestCase
{
    use SignsInClient;

    protected function tearDown(): void
    {
        $this->setEnvironment('SENTRY_DSN', null);
        $this->setEnvironment('SENTRY_RELEASE', null);
        parent::tearDown();
    }

    public function testPagesGiveTheBrowserTheDsnTheReleaseAndTheEnvironment(): void
    {
        $this->setEnvironment('SENTRY_DSN', 'https://public@glitchtip.test/1');
        $this->setEnvironment('SENTRY_RELEASE', 'v2026.12.17.1000');
        $client = self::signedInClient();

        $html = $client->request('GET', '/products')->filter('html');

        self::assertSame('https://public@glitchtip.test/1', $html->attr('data-sentry-dsn'));
        self::assertSame('v2026.12.17.1000', $html->attr('data-sentry-release'));
        self::assertSame('test', $html->attr('data-sentry-environment'));
    }

    public function testPagesStartNothingInTheBrowserWithoutADsn(): void
    {
        $client = self::signedInClient();

        $html = $client->request('GET', '/products')->filter('html');

        self::assertNull($html->attr('data-sentry-dsn'));
        self::assertNull($html->attr('data-sentry-environment'));
        self::assertNull($html->attr('data-sentry-release'));
    }

    private function setEnvironment(string $name, ?string $value): void
    {
        if (null === $value) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);

            return;
        }

        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv($name.'='.$value);
    }
}
