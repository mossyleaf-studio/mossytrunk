<?php

declare(strict_types=1);

namespace App\Accounting\Application\ExportOrders;

use App\Accounting\Domain\Exception\DeclarationPeriodEndsBeforeStart;
use App\Integration\Application\Connectors;
use App\Order\Domain\PaymentMethod;
use App\Shared\Application\Csv;
use App\Shared\Application\Translator;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;

final readonly class ExportOrdersHandler
{
    private const array COLUMNS = ['reference', 'externalReferences', 'date', 'time', 'source', 'event', 'payment', 'items', 'detail', 'subtotal', 'discounts', 'shipping', 'total', 'cost', 'supplies', 'channelCosts', 'margin'];

    public function __construct(
        private OrdersExport $orders,
        private Connectors $connectors,
        private Translator $translator,
    ) {
    }

    public function __invoke(string $from, string $to): OrdersCsv
    {
        $start = BusinessTime::at($from);
        $end = BusinessTime::at($to);
        if ($end < $start) {
            throw new DeclarationPeriodEndsBeforeStart();
        }

        $orders = $this->orders->within(DateRange::fromDates($start, $end));

        $rows = [array_map(fn (string $column): string => $this->translator->trans('export.orders.column.'.$column), self::COLUMNS)];
        foreach ($orders as $order) {
            $placedAt = BusinessTime::local($order->placedAt);
            $rows[] = [
                Csv::text($order->reference),
                Csv::text($order->externalReferences),
                $placedAt->format('d/m/Y'),
                $placedAt->format('H:i'),
                Csv::text($this->connectors->labelOf($order->source)),
                Csv::text($order->eventName ?? ''),
                Csv::text($this->payment($order->paymentMethod)),
                (string) $order->items,
                Csv::text($order->detail),
                self::amount($order->subtotal),
                self::amount($order->discounts),
                self::amount($order->shipping),
                self::amount($order->total),
                self::amount($order->cost),
                self::amount($order->supplies),
                self::amount($order->channelCosts),
                self::amount($order->margin),
            ];
        }

        return new OrdersCsv(
            $this->translator->trans('export.orders.filename', ['from' => $start->format('Y-m-d'), 'to' => $end->format('Y-m-d')]),
            "\u{FEFF}".implode("\r\n", array_map(self::line(...), $rows))."\r\n",
            \count($orders),
        );
    }

    /**
     * @param list<string> $cells
     */
    private static function line(array $cells): string
    {
        return Csv::row($cells, ';');
    }

    private static function amount(Money $money): string
    {
        return Csv::amount($money, ',');
    }

    private function payment(?PaymentMethod $method): string
    {
        return null === $method ? '' : $this->translator->trans('export.orders.payment.'.$method->value);
    }
}
