<?php

declare(strict_types=1);

namespace MossytrunkInvariants\History;

use App\Order\Domain\Order;
use App\Order\Domain\OrderDiscountDesk;
use App\Order\Domain\OrderLines;
use App\Order\Domain\OrderSupplies;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/Generated.php';
require_once __DIR__.'/Till.php';

final class OrderFiguresTest extends TestCase
{
    private const array CHANGES_IN_THE_HISTORIES = ['place', 'placeOn', 'imported', 'refund', 'takeIn', 'recomputeCharges', 'stamp', 'recost', 'discounts', 'lineSet', 'supplySet'];
    private const array CHANGES_NO_FIGURE = ['annotate', 'changeReference', 'settleSaleFee', 'cancel', 'check', 'uncheck'];
    private const array READS = ['note', 'figures', 'shipping', 'id', 'reference', 'referenceSubject', 'channelId', 'eventId', 'placedAt', 'source', 'importedSet', 'lifecycle', 'billing', 'requireOpen', 'recordFigures', 'isCancelled', 'isRefunded', 'refundedAt', 'checkedAt', 'postage', 'unknownCostLines', 'unidentifiedLines', 'paymentMethod', 'lines', 'itemCount', 'appliedDiscounts', 'workspace'];
    private const array PARTS = [
        OrderLines::class => ['stock', 'absorb', 'move', 'fillMissingCosts', 'toIdentify', 'identify', 'markOutsideCatalogue', 'recost', 'raiseTo', 'toSplit', 'matching', 'replace', 'total', 'all'],
        OrderDiscountDesk::class => ['apply', 'settleCharge', 'grant', 'withdraw', 'cover', 'raisePrices', 'moveSales', 'splitLine'],
        OrderSupplies::class => ['add', 'items', 'absorb', 'recost', 'remove'],
    ];

    public function testAnOrderAlwaysRecordsWhatItsLinesAddUpTo(): void
    {
        $failure = Generated::firstFailure($this->history(...), static fn (array $steps): ?string => (new Till())->problemAfter($steps));
        self::assertNull($failure, (string) $failure);
    }

    public function testEveryWayToChangeAnOrderIsInTheHistories(): void
    {
        self::assertSame([], array_values(array_diff($this->publicMethods(Order::class), self::CHANGES_IN_THE_HISTORIES, self::CHANGES_NO_FIGURE, self::READS)), 'Order has public methods this check does not know. Add each one that changes an order to Till::apply().');
        foreach (self::PARTS as $part => $known) {
            self::assertSame([], array_values(array_diff($this->publicMethods($part), $known)), "{$part} has public methods this check does not know. Add each one that changes an order to Till::apply().");
        }
    }

    /**
     * @param class-string $class
     *
     * @return list<string>
     */
    private function publicMethods(string $class): array
    {
        return array_values(array_diff(array_map(static fn (\ReflectionMethod $method): string => $method->getName(), (new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC)), ['__construct']));
    }

    /**
     * @return list<array<mixed>>
     */
    private function history(): array
    {
        $kinds = ['grant', 'withdraw', 'identify', 'mark outside the catalogue', 'split', 'merge', 'move sales', 'use supply', 'take supply off', 'stamp', 'correct a lot', 'fill costs', 'cover discounts', 'charge', 'settle', 'refund'];
        $steps = [];
        for ($number = 0, $orders = mt_rand(1, 3); $number < $orders; ++$number) {
            $steps[] = 0 === mt_rand(0, 1)
                ? ['place', $number, $this->quantities(), [null, 'sticker', 'print'][mt_rand(0, 2)], mt_rand(0, 900)]
                : ['import', $number, $this->quantities(), mt_rand(0, 4_000), mt_rand(0, 6_000), mt_rand(0, 500)];
        }
        for ($length = mt_rand(1, 8); $length > 0; --$length) {
            $kind = $kinds[mt_rand(0, \count($kinds) - 1)];
            $order = mt_rand(0, $orders - 1);
            $product = ['sticker', 'print', 'shirt'][mt_rand(0, 2)];
            $steps[] = [$kind, $order, ...match ($kind) {
                'grant', 'withdraw' => [mt_rand(0, 2)],
                'identify', 'fill costs', 'correct a lot' => [$product, mt_rand(0, 2_000)],
                'split' => [$this->quantities(), 0 === mt_rand(0, 2)],
                'merge' => [mt_rand(0, $orders - 1)],
                'move sales' => [$product, ['sticker', 'print', 'shirt'][mt_rand(0, 2)], 0 === mt_rand(0, 1)],
                'use supply' => [mt_rand(1, 3)],
                'stamp' => [mt_rand(0, 900)],
                'settle' => [mt_rand(0, 6_000)],
                'cover discounts' => [$product],
                default => [],
            }];
        }

        return $steps;
    }

    /**
     * @return array<string, int>
     */
    private function quantities(): array
    {
        return array_filter(['sticker' => mt_rand(0, 4), 'print' => mt_rand(0, 2), 'shirt' => mt_rand(0, 2)]) ?: ['sticker' => 1];
    }
}
