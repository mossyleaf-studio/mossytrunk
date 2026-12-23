<?php

declare(strict_types=1);

namespace App\Reporting\Application\GetEventReport;

use App\Event\Domain\Event;
use App\Event\Domain\ExpenseShare;
use App\Event\Domain\ExpenseShares;
use App\Product\Domain\Product;
use App\Reporting\Domain\ProductSales;
use App\Reporting\Domain\SalesFigures;
use App\Shared\Domain\UrssafContribution;

final readonly class EventReportView
{
    /**
     * @param array{count: int, grossSales: int, discounts: int, turnover: int, costOfGoods: int, groups: list<array{category: string|null, products: list<array{name: string, outsideCatalogue: bool, variants: list<array{variant: string, quantity: int, sales: int, cost: int, unknownCost: bool}>, quantity: int, sales: int, cost: int, unknownCost: bool}>, quantity: int, sales: int, cost: int, unknownCost: bool}>} $orders
     * @param array{items: list<array{label: string, amount: int, sharedBy: int}>, total: int}                                                                                                                                                                                                                                                                                                                                $expenses
     * @param array{rate: int|float, base: int, amount: int}                                                                                                                                                                                                                                                                                                                                                                  $urssaf
     * @param array{turnover: int, costOfGoods: int, supplies: int, consumedSupplies: int, channelCosts: int, expenses: int, donations: int, urssaf: int, result: int}                                                                                                                                                                                                                                                        $total
     */
    public function __construct(
        public array $orders,
        public array $expenses,
        public array $urssaf,
        public array $total,
    ) {
    }

    /**
     * @param list<ProductSales>     $productSales
     * @param array<string, Product> $products
     */
    public static function of(Event $event, SalesFigures $result, ExpenseShares $shares, array $productSales, array $products = []): self
    {
        return new self(
            orders: [
                'count' => $result->orderCount,
                'grossSales' => $result->grossSales->amount(),
                'discounts' => $result->discounts->amount(),
                'turnover' => $result->turnover->amount(),
                'costOfGoods' => $result->costOfGoods->amount(),
                'groups' => OrderRecap::group($productSales, $products),
            ],
            expenses: [
                'items' => array_map(static fn (ExpenseShare $share): array => ['label' => $share->expense->label(), 'amount' => $share->amount->amount(), 'sharedBy' => $share->sharedBy], $shares->of($event)),
                'total' => $result->expenses->amount(),
            ],
            urssaf: [
                'rate' => UrssafContribution::GOODS_RATE_BASIS_POINTS / 100,
                'base' => $result->turnover->amount(),
                'amount' => $result->urssaf->amount(),
            ],
            total: [
                'turnover' => $result->turnover->amount(),
                'costOfGoods' => $result->costOfGoods->amount(),
                'supplies' => $result->supplies->amount(),
                'consumedSupplies' => $result->consumedSupplies->amount(),
                'channelCosts' => $result->channelCosts->amount(),
                'expenses' => $result->expenses->amount(),
                'donations' => $result->donations->amount(),
                'urssaf' => $result->urssaf->amount(),
                'result' => $result->result->amount(),
            ],
        );
    }
}
