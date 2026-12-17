<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Presentation\Api;

use App\Product\Presentation\Api\BatchChannelPricePayload;
use PHPUnit\Framework\TestCase;

final class BatchChannelPricePayloadTest extends TestCase
{
    public function testAPercentIsKeptToTheBasisPoint(): void
    {
        $change = (new BatchChannelPricePayload(adjustment: 12.345, adjustmentUnit: BatchChannelPricePayload::PERCENT))->toChange();

        self::assertSame(1_235, $change->adjustmentBasisPoints);
        self::assertSame(0, $change->adjustmentCents);
    }

    public function testACentsAdjustmentIsNotScaled(): void
    {
        $change = (new BatchChannelPricePayload(adjustment: -150))->toChange();

        self::assertSame(-150, $change->adjustmentCents);
        self::assertSame(0, $change->adjustmentBasisPoints);
    }
}
