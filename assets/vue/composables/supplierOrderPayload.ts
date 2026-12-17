import type { Currency, SupplierOrderPayload } from '../types/supplierOrder.ts';
import type { PriceGroup } from './supplierOrderGroups.ts';
import { effectivePrices } from './supplierOrderGroups.ts';

export interface SupplierOrderFormLine {
    productId: string;
    variant: string | null;
    label: string;
    quantity: number | null;
    totalPrice: number | null;
    received: number | null;
    group: string | null;
}

export interface SupplierOrderForm {
    supplierId: string;
    orderedOn: string;
    receivedOn: string;
    supplierReference: string;
    lines: SupplierOrderFormLine[];
    groups: PriceGroup[];
    deliveryFees: number | null;
    currency: Currency;
    exchangeRate: number | null;
}

export function toPayload(form: SupplierOrderForm, { received, discount }: { received: boolean; discount: number }): SupplierOrderPayload {
    const prices = effectivePrices(form.lines, form.groups);
    const nameOf = (id: string | null): string | null => form.groups.find((group) => group.id === id)?.name.trim() ?? null;
    return {
        supplierId: form.supplierId,
        orderedOn: form.orderedOn,
        receivedOn: received ? form.receivedOn : null,
        supplierReference: form.supplierReference.trim() || null,
        lines: form.lines.map(({ productId, variant, quantity, received: got, group }, index) => ({ productId, variant, quantity: quantity ?? 0, totalPrice: prices[index] ?? 0, received: received ? got : null, group: nameOf(group) })),
        discount,
        deliveryFees: form.deliveryFees ?? 0,
        currency: form.currency,
        exchangeRate: form.currency === 'USD' ? form.exchangeRate ?? 0 : 1,
    };
}
