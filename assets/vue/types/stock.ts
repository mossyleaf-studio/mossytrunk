import type { Cents } from '../composables/cents.ts';

export interface StockSheetLine {
    productId: string;
    variant: string | null;
    label: string;
    categoryName: string | null;
    onHand: number;
    soldAtEvent: number;
    supply: boolean;
}

export interface StockCheckLine {
    id: string;
    label: string;
    expected: number;
    counted: number;
    missing: number;
    surplus: number;
    lossCost: Cents;
    unexplained: number;
    supply: boolean;
    consumed: number;
    consumedCost: Cents;
    dismissed: boolean;
    missedSales: Cents;
}

export interface StockCheck {
    id: string;
    checkedAt: string;
    unexplainedUnits: number;
    missedSales: Cents;
    lines: StockCheckLine[];
}
