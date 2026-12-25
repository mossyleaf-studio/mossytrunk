import type { Cents } from './cents.ts';

export type AbcClass = 'A' | 'B' | 'C';
export type StockLevel = 'out' | 'low' | 'ok';
export type Quadrant = 'star' | 'workhorse' | 'puzzle' | 'dog';
export type Verdict = 'too_early' | 'discontinue' | 'restock' | 'reprice' | 'watch' | 'keep';

export interface ReportPeriod {
    choice: string;
    from: string;
    to: string;
}

export interface ReportedProduct {
    id: string;
    name: string;
    categoryId: string;
    categoryName: string;
    units: number;
    fullPriceUnits: number;
    discountedUnits: number;
    gross: Cents;
    discountedGross: Cents;
    discount: Cents;
    revenue: Cents;
    cost: Cents;
    margin: Cents;
    unknownCost: boolean;
    onHand: number;
}

export interface CategorySales {
    id: string;
    name: string;
    units: number;
    revenue: Cents;
    margin: Cents;
}

export interface PreviousSales {
    from: string;
    to: string;
    orders: number;
    gross: Cents;
    revenue: Cents;
    discount: Cents;
    margin: Cents;
}

export interface ProductsReport {
    period: ReportPeriod;
    years: number[];
    products: ReportedProduct[];
    totals: {
        units: number;
        discountedUnits: number;
        gross: Cents;
        revenue: Cents;
        discount: Cents;
        margin: Cents;
        orders: number;
        unknownCostRevenue: Cents;
    };
    categories: CategorySales[];
    previous: PreviousSales | null;
}

export interface AnalysisEvent {
    id: string;
    name: string;
    from: string;
    to: string;
    orders: number;
}

export interface AnalysisCategory {
    id: string;
    name: string;
    judged: number;
    averagePace: number | null;
    popularFrom: number | null;
    averageUnitMargin: Cents | null;
    unitMarginFrom: Cents | null;
}

export interface AnalysisProduct extends ReportedProduct {
    unitMargin: Cents | null;
    availableSince: string;
    exposure: number;
    ordersSinceArrival: number;
    per100Orders: number | null;
    class: AbcClass;
    quadrant: Quadrant | null;
    cumulativeMargin: Cents;
    coverOrders: number | null;
    stock: StockLevel | null;
    byEvent: (number | null)[];
    offEvent: number;
    reason: string | null;
    verdict: Verdict | null;
}

export interface ProductsAnalysis {
    rules: {
        enoughOrders: number;
        popularPercent: number;
        profitablePercent: number;
        classAPercent: number;
        classBPercent: number;
    };
    period: ReportPeriod & { current: boolean };
    orders: number;
    offEventOrders: number;
    events: AnalysisEvent[];
    busiestEvent: AnalysisEvent | null;
    categories: AnalysisCategory[];
    products: AnalysisProduct[];
    totals: {
        units: number;
        discountedUnits: number;
        revenue: Cents;
        margin: Cents;
        onHand: number;
        sleepingStock: { cost: Cents; stockCost: Cents } | null;
    };
}
