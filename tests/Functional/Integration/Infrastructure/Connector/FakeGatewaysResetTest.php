<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Application\Exception\ServiceUnreachable;
use App\Integration\Application\StockedCategory;
use App\Integration\Application\StockedItem;
use App\Integration\Application\StockedProduct;
use App\Integration\Application\UpcomingEvent;
use App\Integration\Infrastructure\Connector\Etsy\EtsyApp;
use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Integration\Infrastructure\Connector\SumUp\SumUpCredentials;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Integration\Infrastructure\Connector\Website\WebsiteAccess;
use App\Shared\Domain\Money;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FakeGatewaysResetTest extends KernelTestCase
{
    public function testTheWebsiteForgetsItsPublishedCatalogue(): void
    {
        $website = self::getContainer()->get(FakeWebsiteGateway::class);
        $access = new WebsiteAccess('https://shop.example', 'token', 'Site web');
        $product = new StockedProduct('01JD3V5M8Q0000000000000002', 'STK-001', 'Mousse', new StockedCategory('01JD3V5M8Q00000000000000T2', 'Sticker'), 'Sticker Mousse', Money::cents(400), [new StockedItem(null, 'STK-001', 3, Money::cents(400))]);
        $website->replaceCatalogue($access, [$product], [new UpcomingEvent('01JD3V5M8Q00000000000000E1', 'Japan Expo', 'Villepinte', '2030-07-04', '2030-07-07')], ['ML-1']);

        $website->reset();

        self::assertSame([], $website->published());
        self::assertSame([], $website->leftOut());
        self::assertSame([], $website->events());
        self::assertSame(0, $website->calls());
        self::assertSame(1, $website->replaceCatalogue($access, [$product], [], [])->created);
    }

    public function testEtsyForgetsItsCallsFailuresAndUpdates(): void
    {
        $etsy = self::getContainer()->get(FakeEtsyGateway::class);
        $app = new EtsyApp('keystring', 'secret');
        $etsy->willFailReceipts(new ServiceUnreachable('Etsy', 'api.etsy.com'));
        $etsy->willFailExchange(new ServiceUnreachable('Etsy', 'api.etsy.com'));
        $etsy->updateInventory($app, 'token', '1', []);

        $etsy->reset();

        self::assertSame([], $etsy->updates());
        self::assertSame(0, $etsy->calls());
        self::assertNotSame([], $etsy->paidReceipts($app, 'token', '1', null)->receipts);
        self::assertSame('fake-access', $etsy->exchangeCode($app, 'code', 'verifier', 'uri')->accessToken);
    }

    public function testSumUpForgetsTheTransactionsItWasToldToReturn(): void
    {
        $sumUp = self::getContainer()->get(FakeSumUpGateway::class);
        $credentials = new SumUpCredentials('key', 'MC');
        $sumUp->willReturn([]);
        $sumUp->successfulPayments($credentials, null);

        $sumUp->reset();

        self::assertSame(0, $sumUp->calls());
        self::assertNotSame(0, \count([...$sumUp->successfulPayments($credentials, null)]));
    }
}
