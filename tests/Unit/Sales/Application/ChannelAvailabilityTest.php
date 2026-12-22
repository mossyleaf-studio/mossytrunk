<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application;

use App\Integration\Application\Connectors;
use App\Integration\Application\LinePrices;
use App\Integration\Application\SalesConnector;
use App\Integration\Application\ServiceDescription;
use App\Integration\Domain\SalesContext;
use App\Integration\Domain\UnknownItems;
use App\Sales\Application\ChannelAvailability;
use App\Sales\Domain\Exception\ChannelNameTaken;
use App\Sales\Domain\Exception\ServiceAlreadyLinked;
use App\Sales\Domain\Exception\UnknownSalesService;
use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Translator;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class ChannelAvailabilityTest extends TestCase
{
    public function testAChannelNameIsTakenByAnotherChannelOnly(): void
    {
        $etsy = SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get());
        $availability = $this->availability($etsy);
        $availability->assertNameFree('Etsy', $etsy);

        $this->expectExceptionObject(new ChannelNameTaken('etsy'));

        $availability->assertNameFree(' etsy ');
    }

    public function testOnlyAKnownServiceCanBeLinked(): void
    {
        $this->expectExceptionObject(new UnknownSalesService('ebay'));

        $this->availability(SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get()))->assertServiceFree('ebay');
    }

    public function testAServiceFeedsOneChannelOnly(): void
    {
        $etsy = SalesChannel::open(TestWorkspace::get(), 'Boutique', TestMoment::get(), service: 'etsy');
        $availability = $this->availability($etsy);
        $availability->assertServiceFree('etsy', $etsy);

        $this->expectExceptionObject(new ServiceAlreadyLinked('Etsy', 'Boutique'));

        $availability->assertServiceFree('etsy');
    }

    private function availability(SalesChannel $existing): ChannelAvailability
    {
        $channels = self::createStub(SalesChannelRepository::class);
        $channels->method('all')->willReturn([$existing]);
        $channels->method('linkedTo')->willReturn($existing);
        $etsy = self::createStub(SalesConnector::class);
        $etsy->method('describe')->willReturn(new ServiceDescription('etsy', 'Etsy', '', [], SalesContext::Online, UnknownItems::LinkByHand, LinePrices::cases()[0]));

        return new ChannelAvailability($channels, new Connectors([$etsy], self::createStub(Translator::class)));
    }
}
