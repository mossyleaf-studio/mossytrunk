<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Presentation;

use App\Shared\Presentation\TimeLimit;
use PHPUnit\Framework\TestCase;

final class TimeLimitTest extends TestCase
{
    public function testItRaisesTheLimitWhileTheWorkRunsThenPutsTheOldOneBack(): void
    {
        $before = ini_get('max_execution_time');

        $during = (new TimeLimit())->allow(300, static fn (): string => (string) ini_get('max_execution_time'));

        self::assertSame('300', $during);
        self::assertSame($before, ini_get('max_execution_time'));
    }

    public function testItPutsTheOldLimitBackWhenTheWorkFails(): void
    {
        $before = ini_get('max_execution_time');

        try {
            (new TimeLimit())->allow(300, static fn (): never => throw new \RuntimeException());
        } catch (\RuntimeException) {
        }

        self::assertSame($before, ini_get('max_execution_time'));
    }
}
