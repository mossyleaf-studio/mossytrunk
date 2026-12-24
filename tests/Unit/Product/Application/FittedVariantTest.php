<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Product\Application\FittedVariant;
use PHPUnit\Framework\TestCase;

final class FittedVariantTest extends TestCase
{
    public function testOnlyAPartLongerThanOneHundredCharactersIsShortened(): void
    {
        $limit = str_repeat('é', 100);

        self::assertSame($limit, FittedVariant::of($limit, []));
        self::assertSame('A4 · '.$limit, FittedVariant::of('a4 · '.$limit, ['A4']));
        self::assertSame(str_repeat('é', 91).'~'.hash('crc32b', $limit.'é'), FittedVariant::of($limit.'é', []));
        self::assertSame(str_repeat('é', 91).'~'.hash('crc32b', $limit.'é'), mb_strtolower(FittedVariant::of(mb_strtoupper($limit.'é'), [])));
    }

    public function testACombinationHoldsTwoHundredAndFiftyFiveCharactersAtMost(): void
    {
        $format = str_repeat('é', 152);
        $option = str_repeat('é', 100);

        self::assertSame($format.' · '.$option, FittedVariant::of($format.' · '.$option, [$format]));
        self::assertSame(100, mb_strlen(FittedVariant::of($format.'é · '.$option, [$format.'é'])));
    }

    public function testTheCutLeavesNoSpaceBeforeTheHash(): void
    {
        $long = str_repeat('a', 90).' '.str_repeat('b', 20);

        self::assertSame(str_repeat('a', 90).'~'.hash('crc32b', $long), FittedVariant::of($long, []));
    }
}
