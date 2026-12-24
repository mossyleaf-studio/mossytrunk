<?php

declare(strict_types=1);

namespace App\Tests\Unit\Purchasing\Application;

use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Purchasing\Domain\Exception\ReceptionOnNewSupplierOrder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SupplierOrderDraftTest extends TestCase
{
    #[DataProvider('receptions')]
    public function testADraftCarryingAReceptionIsRefused(?string $receivedOn, ?int $received): void
    {
        $this->expectException(ReceptionOnNewSupplierOrder::class);

        $this->draft($receivedOn, $received)->requireNoReception();
    }

    /**
     * @return iterable<string, array{?string, ?int}>
     */
    public static function receptions(): iterable
    {
        yield 'a date' => ['2026-07-02', null];
        yield 'a received quantity, even none' => [null, 0];
    }

    public function testADraftWithoutAReceptionPasses(): void
    {
        $this->expectNotToPerformAssertions();

        $this->draft(null, null)->requireNoReception();
    }

    private function draft(?string $receivedOn, ?int $received): SupplierOrderDraft
    {
        return new SupplierOrderDraft('supplier', new \DateTimeImmutable('2026-07-01'), [new PurchaseLine('product', null, 1, 100, $received)], 0, 0, null, null === $receivedOn ? null : new \DateTimeImmutable($receivedOn));
    }
}
