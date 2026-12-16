<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Integration;

use App\Application\Integration\ServiceField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceFieldTest extends TestCase
{
    #[DataProvider('cases')]
    public function testAFieldIsMissingOnlyWhenRequiredEmptyAndNotKept(bool $required, string $typed, bool $kept, bool $missing): void
    {
        self::assertSame($missing, (new ServiceField('token', 'Token', required: $required))->isMissing($typed, $kept));
    }

    /**
     * @return iterable<string, array{bool, string, bool, bool}>
     */
    public static function cases(): iterable
    {
        yield 'required and empty' => [true, '', false, true];
        yield 'required and typed' => [true, 'x', false, false];
        yield 'required and kept' => [true, '', true, false];
        yield 'optional and empty' => [false, '', false, false];
    }
}
