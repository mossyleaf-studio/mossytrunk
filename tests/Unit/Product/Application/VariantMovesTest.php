<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Product\Application\Variants\VariantMoves;
use App\Product\Application\Variants\VariantRelabelling;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class VariantMovesTest extends TestCase
{
    public function testProductsMovingTheSameWayAreRelabelledTogether(): void
    {
        [$first, $second, $third, $fourth] = [new Ulid(), new Ulid(), new Ulid(), new Ulid()];
        $moves = new VariantMoves();
        $moves->add($first, null, 'vert');
        $moves->add($second, null, 'vert');
        $moves->add($third, null, 'bleu');
        $moves->add($fourth, 'A4', 'vert');

        $relabelled = [];
        $relabelling = self::createStub(VariantRelabelling::class);
        $relabelling->method('move')->willReturnCallback(static function (array $productIds, ?string $from, string $to) use (&$relabelled): void {
            $relabelled[] = [$productIds, $from, $to];
        });
        $moves->applyWith($relabelling);

        self::assertSame([[[$first, $second], null, 'vert'], [[$third], null, 'bleu'], [[$fourth], 'A4', 'vert']], $relabelled);
    }
}
