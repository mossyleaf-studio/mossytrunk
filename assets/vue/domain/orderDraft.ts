import type { RequestedLine } from './orderPayload.ts';

export const MAX_QUANTITY = 1_000_000;

export interface DraftLine extends RequestedLine {
    key: string;
}

export type AddedLine = Pick<RequestedLine, 'productId' | 'quantity'> & { variant?: string | null };

export function removeLine(lines: DraftLine[], key: string): void {
    const index = lines.findIndex((line) => line.key === key);
    if (index !== -1) lines.splice(index, 1);
}

export function addLine(lines: DraftLine[], { productId, variant, quantity }: AddedLine): void {
    const existing = lines.find((line) => line.productId === productId && line.variant === (variant ?? null));
    if (existing) {
        existing.quantity = Math.min(MAX_QUANTITY, existing.quantity + quantity);
        return;
    }
    lines.push({ key: `${productId}|${variant ?? ''}`, productId, variant: variant ?? null, quantity });
}

export function setLineQuantity(lines: DraftLine[], key: string, quantity: number): void {
    const line = lines.find((candidate) => candidate.key === key);
    if (!line) return;
    if (quantity < 1) {
        removeLine(lines, key);
        return;
    }
    line.quantity = quantity;
}

export const requestedOf = (lines: DraftLine[]): RequestedLine[] => lines.map(({ productId, variant, quantity }) => ({ productId, variant, quantity }));
