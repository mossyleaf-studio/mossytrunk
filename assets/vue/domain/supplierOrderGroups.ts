import { proportionally } from './cents.ts';

export interface SupplierOrderFormLine {
    productId: string;
    variant: string | null;
    label: string;
    quantity: number | null;
    totalPrice: number | null;
    received: number | null;
    group: string | null;
}

export interface PriceGroup {
    id: string;
    price: number | null;
}

export interface GroupedLine {
    quantity: number | null;
    totalPrice: number | null;
    group: string | null;
}

export interface Grouped<L extends GroupedLine = SupplierOrderFormLine> {
    lines: L[];
    groups: PriceGroup[];
}

export interface AddedLine {
    productId: string;
    variant: string | null;
    label: string;
    quantity: number;
}

export type BalanceState = 'empty' | 'balanced' | 'missing' | 'over';
export interface Balance {
    state: BalanceState;
    sum: number;
    gap: number;
}

export interface ValidationMessages {
    linePrice: string;
    groupPrice: string;
    form: string;
}

let sequence = 0;
export const lineKey = (line: { productId: string; variant: string | null }): string => `${line.productId}|${line.variant ?? ''}`;
const membersOf = (lines: GroupedLine[], id: string): number[] => lines.flatMap((line, index) => (line.group === id ? [index] : []));

export function effectivePrices(lines: GroupedLine[], groups: PriceGroup[]): (number | null)[] {
    const prices = lines.map((line) => line.totalPrice);
    for (const { id, price } of groups) {
        const members = membersOf(lines, id);
        const open = members.filter((index) => lines[index].totalPrice === null);
        const fixed = members.reduce((sum, index) => sum + (lines[index].totalPrice ?? 0), 0);
        if (price === null || price < fixed || open.length === 0) continue;
        const shares = proportionally(price - fixed, open.map((index) => lines[index].quantity ?? 0));
        open.forEach((index, rank) => { prices[index] = shares[rank]; });
    }
    return prices;
}

export function balanceOf(group: PriceGroup, lines: GroupedLine[], prices: (number | null)[]): Balance {
    const sum = membersOf(lines, group.id).reduce((total, index) => total + (prices[index] ?? 0), 0);
    if (group.price === null) return { state: 'empty', sum, gap: 0 };
    const gap = group.price - sum;
    if (gap === 0) return { state: 'balanced', sum, gap };
    return { state: gap > 0 ? 'missing' : 'over', sum, gap };
}

export function createGroup(groups: PriceGroup[]): PriceGroup {
    sequence += 1;
    const group = { id: `${Date.now().toString(36)}-${sequence}`, price: null };
    groups.push(group);
    return group;
}

function prune({ lines, groups }: Grouped): void {
    for (let index = groups.length - 1; index >= 0; index -= 1) {
        if (membersOf(lines, groups[index].id).length === 0) groups.splice(index, 1);
    }
}

function sortByDisplay({ lines, groups }: Grouped): void {
    const rank = (line: GroupedLine): number => {
        const position = groups.findIndex((group) => group.id === line.group);
        return position < 0 ? groups.length : position;
    };
    lines.splice(0, lines.length, ...[...lines].sort((a, b) => rank(a) - rank(b)));
}

export function moveLines(grouped: Grouped, indices: number[], id: string | null): void {
    indices.forEach((index) => { grouped.lines[index].group = id; });
    prune(grouped);
    sortByDisplay(grouped);
}

export function moveToNewGroup(grouped: Grouped, indices: number[]): PriceGroup {
    const group = createGroup(grouped.groups);
    moveLines(grouped, indices, group.id);
    return group;
}

export function ungroup({ lines, groups }: Grouped, id: string): void {
    const prices = effectivePrices(lines, groups);
    membersOf(lines, id).forEach((index) => {
        lines[index].totalPrice = prices[index];
        lines[index].group = null;
    });
    groups.splice(groups.findIndex((group) => group.id === id), 1);
    sortByDisplay({ lines, groups });
}

export function removeLine(grouped: Grouped, index: number): void {
    grouped.lines.splice(index, 1);
    prune(grouped);
}

export function addLines(grouped: Grouped, added: AddedLine[], asGroup: boolean, received: boolean): void {
    let target: PriceGroup | null = null;
    for (const item of added) {
        const existing = grouped.lines.find((line) => line.productId === item.productId && line.variant === item.variant);
        if (existing) {
            existing.quantity = (existing.quantity ?? 0) + item.quantity;
            if (received) existing.received = (existing.received ?? 0) + item.quantity;
            continue;
        }
        if (asGroup && added.length > 1) target ??= createGroup(grouped.groups);
        grouped.lines.push({ ...item, totalPrice: null, received: received ? item.quantity : null, group: target?.id ?? null });
    }
    sortByDisplay(grouped);
}

export function groupLines(saved: SupplierOrderFormLine[]): Grouped {
    const groups: PriceGroup[] = [];
    const lines = saved.map((line) => ({ ...line }));
    const ids = new Map<string, string>();
    lines.forEach((line) => {
        if (line.group === null) return;
        if (!ids.has(line.group)) ids.set(line.group, createGroup(groups).id);
        line.group = ids.get(line.group) ?? null;
    });
    groups.forEach((group) => { group.price = membersOf(lines, group.id).reduce((sum, index) => sum + (lines[index].totalPrice ?? 0), 0); });
    return { lines, groups };
}

export function validate({ lines, groups }: Grouped, text: ValidationMessages): Record<string, string> {
    const errors: Record<string, string> = {};
    const prices = effectivePrices(lines, groups);
    lines.forEach((line, index) => { if (!line.group && line.totalPrice === null) errors[`lines[${index}].totalPrice`] = text.linePrice; });
    groups.forEach((group) => {
        if (group.price === null) errors[`groups.${group.id}.price`] = text.groupPrice;
        else if (balanceOf(group, lines, prices).state !== 'balanced') errors[`groups.${group.id}.balance`] = text.form;
    });
    return Object.keys(errors).length ? { ...errors, form: text.form } : errors;
}
