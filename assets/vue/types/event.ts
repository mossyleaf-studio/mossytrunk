import type { Cents } from '../composables/cents.ts';

export interface EventSummary {
    id: string;
    name: string;
    location: string;
    startDate: string;
    endDate: string;
    days: number;
    expensesTotal: Cents;
    orderCount: number;
    turnover: Cents;
    costOfGoods: Cents;
    urssaf: Cents;
    result: Cents;
    timing: string;
    unexplainedUnits: number;
}
