import type { Cents } from '../composables/cents.ts';
import type { DashboardChecks } from '../composables/todoRows.ts';

export interface SalesFigures {
    orderCount: number;
    grossSales: Cents;
    discounts: Cents;
    shipping: Cents;
    turnover: Cents;
    costOfGoods: Cents;
    supplies: Cents;
    consumedSupplies: Cents;
    channelCosts: Cents;
    expenses: Cents;
    donations: Cents;
    urssaf: Cents;
    result: Cents;
}

export interface Dashboard {
    year: number;
    years: number[];
    months: (SalesFigures & { month: number })[];
    total: SalesFigures;
    byYear: (SalesFigures & { year: number })[];
    events: { id: string; name: string; startDate: string; turnover: Cents; result: Cents }[];
    products: { id: string; name: string; categoryName: string | null; quantity: number; sales: Cents }[];
    categories: { name: string | null; quantity: number; sales: Cents }[];
    alerts: DashboardChecks['alerts'];
}
