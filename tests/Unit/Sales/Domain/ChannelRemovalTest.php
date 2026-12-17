<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain;

use App\Sales\Domain\ChannelRemoval;
use App\Sales\Domain\Exception\MainChannelKept;
use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class ChannelRemovalTest extends TestCase
{
    public function testTheMainChannelIsKept(): void
    {
        $channels = $this->createMock(SalesChannelRepository::class);
        $channels->expects(self::never())->method('remove');

        $this->expectException(MainChannelKept::class);

        (new ChannelRemoval($channels))->remove(SalesChannel::main(TestWorkspace::get(), 'Marchés', TestMoment::get()));
    }

    public function testAnotherChannelIsRemoved(): void
    {
        $channel = SalesChannel::open(TestWorkspace::get(), 'Boutique', TestMoment::get());
        $channels = $this->createMock(SalesChannelRepository::class);
        $channels->expects(self::once())->method('remove')->with($channel);

        (new ChannelRemoval($channels))->remove($channel);
    }
}
