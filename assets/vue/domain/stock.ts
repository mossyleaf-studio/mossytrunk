import type { Cents } from './cents.ts';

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

export interface StockEntryPayload {
    productId: string;
    variant: string | null;
    quantity: number;
    totalPaid: Cents | null;
}

export interface CountedLinePayload {
    productId: string;
    variant: string | null;
    counted: number;
}

export type StockCounts = Record<string, number | null | undefined>;

export const countKey = (line: Pick<StockSheetLine, 'productId' | 'variant'>): string => `${line.productId}|${line.variant ?? ''}`;

const isCounted = (counts: StockCounts, line: StockSheetLine) => (counts[countKey(line)] ?? null) !== null;

export const countedLines = (sheet: StockSheetLine[], counts: StockCounts) => sheet.filter((line) => isCounted(counts, line));

export const soldOrCounted = (sheet: StockSheetLine[], counts: StockCounts) => sheet.filter((line) => line.supply || line.soldAtEvent > 0 || isCounted(counts, line));

export const startsSoldOnly = (sheet: StockSheetLine[]) => sheet.some((line) => line.soldAtEvent > 0);

export const countedPayload = (lines: StockSheetLine[], counts: StockCounts): CountedLinePayload[] =>
    lines.map((line) => ({ productId: line.productId, variant: line.variant, counted: counts[countKey(line)] as number }));

export const lineRefusals = (sent: StockSheetLine[], fieldErrors: Record<string, string | undefined>): Record<string, string | undefined> =>
    Object.fromEntries(sent.map((line, index) => [countKey(line), fieldErrors[`items[${index}].counted`]]));

export const lastCheckedAt = (checks: StockCheck[]): string | null => checks.map((check) => check.checkedAt).sort().at(-1) ?? null;
