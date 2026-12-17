<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain;

use App\Sales\Domain\ChannelKind;
use App\Sales\Domain\Exception\EmptyChannelName;
use App\Sales\Domain\Exception\MainChannelNotAMarket;
use App\Sales\Domain\SalesChannel;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class SalesChannelTest extends TestCase
{
    public function testNameIsTrimmedAndServiceIsOptional(): void
    {
        $channel = SalesChannel::open(TestWorkspace::get(), '  Boutique Etsy ', TestMoment::get(), service: ' ');

        self::assertSame('Boutique Etsy', $channel->name());
        self::assertNull($channel->service());
        self::assertTrue($channel->isNamed('boutique etsy'));

        $channel->linkTo('etsy');
        self::assertSame('etsy', $channel->service());
    }

    public function testNameIsRequired(): void
    {
        $this->expectException(EmptyChannelName::class);

        SalesChannel::open(TestWorkspace::get(), '   ', TestMoment::get());
    }

    public function testTheMainChannelStaysAMarket(): void
    {
        $main = SalesChannel::main(TestWorkspace::get(), 'Marchés', TestMoment::get());
        $main->changeKind(ChannelKind::Market);
        self::assertSame(ChannelKind::Market, $main->kind());

        $this->expectException(MainChannelNotAMarket::class);
        $main->changeKind(ChannelKind::Online);
    }

    public function testAnotherChannelCanChangeKind(): void
    {
        $channel = SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get());
        $channel->changeKind(ChannelKind::Market);

        self::assertSame(ChannelKind::Market, $channel->kind());
    }
}
