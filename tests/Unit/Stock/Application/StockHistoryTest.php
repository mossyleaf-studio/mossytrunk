<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Application;

use App\Order\Domain\OrderRepository;
use App\Stock\Application\StockHistory;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class StockHistoryTest extends TestCase
{
    public function testARewriteThatFailsLeavesNothingReadForTheNextOne(): void
    {
        $event = new Ulid();
        $checks = $this->createMock(StockCheckRepository::class);
        $checks->expects(self::exactly(2))->method('ofEvent')->willReturn([]);
        $history = new StockHistory($checks, self::createStub(OrderRepository::class), self::createStub(StockRepository::class));

        try {
            $history->during([], static function () use ($history, $event): void {
                $history->ofEvent($event);
                throw new \RuntimeException('refused');
            });
            self::fail('the refusal was swallowed');
        } catch (\RuntimeException) {
        }

        $history->during([], static function () use ($history, $event): void {
            $history->ofEvent($event);
            $history->ofEvent($event);
        });
    }
}
