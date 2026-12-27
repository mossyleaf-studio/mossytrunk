<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application;

use App\Shared\Application\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CsvTest extends TestCase
{
    #[DataProvider('texts')]
    public function testATextIsNeverReadAsAFormula(string $text, string $written): void
    {
        self::assertSame($written, Csv::text($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function texts(): iterable
    {
        yield 'equals' => ['=1+1', "'=1+1"];
        yield 'plus' => ['+1', "'+1"];
        yield 'minus' => ['-1', "'-1"];
        yield 'at' => ['@SUM(A1)', "'@SUM(A1)"];
        yield 'tab' => ["\t=1", "'\t=1"];
        yield 'carriage return' => ["\r=1", "'\r=1"];
        yield 'empty' => ['', ''];
        yield 'further in' => ["a=+-@\t\r", "a=+-@\t\r"];
        yield 'other first character' => [' =1', ' =1'];
    }
}
