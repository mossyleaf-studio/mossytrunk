import type { Cents } from './cents.ts';

export type Currency = 'EUR' | 'USD';

export interface SupplierOrderLine {
    id: string;
    productId: string;
    variant: string | null;
    label: string;
    orderedQuantity: number;
    receivedQuantity: number | null;
    totalPrice: Cents;
    discountShare: Cents;
    feesShare: Cents;
    landedCost: Cents;
    plannedUnitCost: Cents;
    unitCost: Cents | null;
    group: string | null;
}

export interface SupplierOrder {
    id: string;
    reference: string;
    supplierReference: string | null;
    supplier: { id: string; name: string };
    orderedOn: string;
    status: 'ordered' | 'received';
    receivedAt: string | null;
    receivedOn: string | null;
    subtotal: Cents;
    discount: Cents;
    deliveryFees: Cents;
    total: Cents;
    currency: Currency;
    exchangeRate: number;
    totalInEuros: Cents;
    orderedUnits: number;
    receivedUnits: number | null;
    lines: SupplierOrderLine[];
}

export interface SupplierOrderLinePayload {
    productId: string;
    variant: string | null;
    quantity: number;
    totalPrice: number;
    received: number | null | undefined;
    group: string | null;
}

export interface SupplierOrderPayload {
    supplierId: string;
    orderedOn: string;
    receivedOn: string | null;
    supplierReference: string | null;
    lines: SupplierOrderLinePayload[];
    discount: number;
    deliveryFees: number;
    currency: Currency;
    exchangeRate: number;
}

export type PlacedOrderPayload = SupplierOrderPayload & { restockId?: string | null };

export interface ReceivedLinePayload {
    lineId: string;
    received: number | null | undefined;
}

export interface SupplierOrderFormLine {
    productId: string;
    variant: string | null;
    label: string;
    quantity: number | null | undefined;
    totalPrice: Cents | null;
    received: number | null | undefined;
    group: string | null;
}
