import { agendaOf, itemKey, pending } from './usePlanning.js';

export const PLANNING_ROWS = 3;

export interface PlanningItem {
    kind: 'step' | 'restock';
    state: string;
}

export interface DashboardChecks {
    productsWithoutCost: number;
    productsOutOfStock: number;
    productsLowOnStock: number;
}

export type TodoRow =
    | { kind: 'step' | 'restock'; key: string; late: boolean; item: PlanningItem }
    | { kind: 'more'; key: string; count: number }
    | { kind: 'cost'; key: string; count: number }
    | { kind: 'stock'; key: string; out: number; low: number };

export function todoRows(planning: object | null, dashboard: DashboardChecks | null): TodoRow[] {
    const due: PlanningItem[] = planning ? pending([...agendaOf(planning, 'late'), ...agendaOf(planning, 'thisWeek')]) : [];
    const rows: TodoRow[] = due.slice(0, PLANNING_ROWS).map((item) => ({ kind: item.kind, key: itemKey(item), late: item.state === 'late', item }));
    if (due.length > PLANNING_ROWS) rows.push({ kind: 'more', key: 'more', count: due.length - PLANNING_ROWS });
    if (dashboard && dashboard.productsWithoutCost > 0) rows.push({ kind: 'cost', key: 'cost', count: dashboard.productsWithoutCost });
    const out = dashboard?.productsOutOfStock ?? 0;
    const low = dashboard?.productsLowOnStock ?? 0;
    if (out + low > 0) rows.push({ kind: 'stock', key: 'stock', out, low });
    return rows;
}
