<?php

declare(strict_types=1);

namespace App\Tests\Support;

final class TestMoment
{
    public static function get(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-01-15 10:00:00');
    }
}
