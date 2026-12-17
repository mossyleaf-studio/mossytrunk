import type { Currency, SupplierOrderPayload } from '../types/supplierOrder.ts';

export interface SupplierOrderFormLine {
    productId: string;
    variant: string | null;
    label: string;
    quantity: number | null;
    totalPrice: number | null;
    received: number | null;
}

export interface SupplierOrderForm {
    supplierId: string;
    orderedOn: string;
    receivedOn: string;
    supplierReference: string;
    lines: SupplierOrderFormLine[];
    deliveryFees: number | null;
    currency: Currency;
    exchangeRate: number | null;
}

export function toPayload(form: SupplierOrderForm, { received, discount }: { received: boolean; discount: number }): SupplierOrderPayload {
    return {
        supplierId: form.supplierId,
        orderedOn: form.orderedOn,
        receivedOn: received ? form.receivedOn : null,
        supplierReference: form.supplierReference.trim() || null,
        lines: form.lines.map(({ productId, variant, quantity, totalPrice, received: got }) => ({ productId, variant, quantity: quantity ?? 0, totalPrice: totalPrice ?? 0, received: received ? got : null })),
        discount,
        deliveryFees: form.deliveryFees ?? 0,
        currency: form.currency,
        exchangeRate: form.currency === 'USD' ? form.exchangeRate ?? 0 : 1,
    };
}
