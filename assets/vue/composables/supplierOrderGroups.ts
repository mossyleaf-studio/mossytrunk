import { proportionally } from './cents.ts';
import type { SupplierOrderFormLine } from './supplierOrderPayload.ts';

export interface PriceGroup {
    id: string;
    name: string;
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
    groupName: string;
    duplicateName: string;
    groupPrice: string;
    form: string;
}

let sequence = 0;
const sameName = (a: string, b: string): boolean => a.trim().toLowerCase() === b.trim().toLowerCase();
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

export function createGroup(groups: PriceGroup[], name: string): PriceGroup {
    sequence += 1;
    const group = { id: `${Date.now().toString(36)}-${sequence}`, name, price: null };
    groups.push(group);
    return group;
}

export function joinGroup(groups: PriceGroup[], name: string): PriceGroup {
    const capped = name.trim().slice(0, 100);
    return groups.find((group) => sameName(group.name, capped)) ?? createGroup(groups, capped);
}

function prune({ lines, groups }: Grouped): void {
    for (let index = groups.length - 1; index >= 0; index -= 1) {
        if (membersOf(lines, groups[index].id).length === 0) groups.splice(index, 1);
    }
}

export function assignLine(grouped: Grouped, index: number, id: string | null): void {
    grouped.lines[index].group = id;
    prune(grouped);
}

export function moveToNewGroup(grouped: Grouped, index: number, label: (n: number) => string): PriceGroup {
    let n = 1;
    while (grouped.groups.some((group) => sameName(group.name, label(n)))) n += 1;
    const group = createGroup(grouped.groups, label(n));
    assignLine(grouped, index, group.id);
    return group;
}

export function ungroup({ lines, groups }: Grouped, id: string): void {
    const prices = effectivePrices(lines, groups);
    membersOf(lines, id).forEach((index) => {
        lines[index].totalPrice = prices[index];
        lines[index].group = null;
    });
    groups.splice(groups.findIndex((group) => group.id === id), 1);
}

export function removeLine(grouped: Grouped, index: number): void {
    grouped.lines.splice(index, 1);
    prune(grouped);
}

export function addLines(grouped: Grouped, added: AddedLine[], groupName: string | null, received: boolean): void {
    let target: PriceGroup | null = null;
    for (const item of added) {
        const existing = grouped.lines.find((line) => line.productId === item.productId && line.variant === item.variant);
        if (existing) {
            existing.quantity = (existing.quantity ?? 0) + item.quantity;
            if (received) existing.received = (existing.received ?? 0) + item.quantity;
            continue;
        }
        if (groupName && added.length > 1) target ??= joinGroup(grouped.groups, groupName);
        grouped.lines.push({ ...item, totalPrice: null, received: received ? item.quantity : null, group: target?.id ?? null });
    }
}

export function groupLines(saved: (Omit<SupplierOrderFormLine, 'group'> & { group: string | null })[]): Grouped {
    const groups: PriceGroup[] = [];
    const lines = saved.map((line) => ({ ...line, group: line.group === null ? null : joinGroup(groups, line.group).id }));
    groups.forEach((group) => { group.price = membersOf(lines, group.id).reduce((sum, index) => sum + (lines[index].totalPrice ?? 0), 0); });
    return { lines, groups };
}

export function validate({ lines, groups }: Grouped, text: ValidationMessages): Record<string, string> {
    const errors: Record<string, string> = {};
    const prices = effectivePrices(lines, groups);
    lines.forEach((line, index) => { if (!line.group && line.totalPrice === null) errors[`lines[${index}].totalPrice`] = text.linePrice; });
    groups.forEach((group, index) => {
        if (!group.name.trim()) errors[`groups.${group.id}.name`] = text.groupName;
        else if (groups.slice(0, index).some((other) => sameName(other.name, group.name))) errors[`groups.${group.id}.name`] = text.duplicateName;
        if (group.price === null) errors[`groups.${group.id}.price`] = text.groupPrice;
        else if (balanceOf(group, lines, prices).state !== 'balanced') errors[`groups.${group.id}.balance`] = text.form;
    });
    return Object.keys(errors).length ? { ...errors, form: text.form } : errors;
}
