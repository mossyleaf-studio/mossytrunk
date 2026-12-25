import type { Planning } from './planning.ts';
import { agendaOf, itemKey, pending, type AgendaEntry } from './agenda.ts';

export const PLANNING_ROWS = 3;

export const PRODUCT_KINDS = ['article', 'supply'] as const;
export type ProductKind = (typeof PRODUCT_KINDS)[number];

export interface KindAlerts {
    withoutCost: number;
    negativeStock: number;
    lowStock: number;
}

export interface DashboardChecks {
    alerts: Record<ProductKind, KindAlerts>;
}

export type TodoRow =
    | { kind: 'overdue'; key: string; late: true; count: number }
    | { kind: 'step'; key: string; late: boolean; item: Extract<AgendaEntry, { kind: 'step' }> }
    | { kind: 'restock'; key: string; late: boolean; item: Extract<AgendaEntry, { kind: 'restock' }> }
    | { kind: 'commission'; key: string; late: boolean; item: Extract<AgendaEntry, { kind: 'commission' }> }
    | { kind: 'more'; key: string; count: number }
    | { kind: 'cost'; key: string; productKind: ProductKind; count: number }
    | { kind: 'stock'; key: string; productKind: ProductKind; out: number; low: number };

function itemRow(item: AgendaEntry): TodoRow {
    const row = { key: itemKey(item), late: item.state === 'late' };
    if (item.kind === 'step') return { kind: item.kind, ...row, item };
    return item.kind === 'restock' ? { kind: item.kind, ...row, item } : { kind: item.kind, ...row, item };
}

function checkRows(dashboard: DashboardChecks | null): TodoRow[] {
    if (!dashboard) return [];
    const costs = PRODUCT_KINDS.flatMap((productKind): TodoRow[] => {
        const count = dashboard.alerts[productKind].withoutCost;
        return count > 0 ? [{ kind: 'cost', key: `cost-${productKind}`, productKind, count }] : [];
    });
    const stocks = PRODUCT_KINDS.flatMap((productKind): TodoRow[] => {
        const { negativeStock: out, lowStock: low } = dashboard.alerts[productKind];
        return out + low > 0 ? [{ kind: 'stock', key: `stock-${productKind}`, productKind, out, low }] : [];
    });
    return [...costs, ...stocks];
}

export function todoRows(planning: Planning | null, dashboard: DashboardChecks | null): TodoRow[] {
    const due: AgendaEntry[] = planning ? pending([...agendaOf(planning, 'late'), ...agendaOf(planning, 'thisWeek')]) : [];
    const rows: TodoRow[] = due.slice(0, PLANNING_ROWS).map(itemRow);
    if (due.length > PLANNING_ROWS) rows.push({ kind: 'more', key: 'more', count: due.length - PLANNING_ROWS });
    const count = planning?.overdue.length ?? 0;
    const overdue: TodoRow[] = count > 0 ? [{ kind: 'overdue', key: 'overdue', late: true, count }] : [];
    return [...overdue, ...rows, ...checkRows(dashboard)];
}
