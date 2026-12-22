import type { Cents } from '../composables/cents.ts';

export interface OrderLine {
    id: string;
    productId: string | null;
    label: string;
    quantity: number;
    unitPrice: Cents;
    total: Cents;
    unitCost: Cents;
    cost: Cents;
    outsideCatalogue: boolean;
}

export interface OrderDiscount {
    label: string;
    amount: Cents;
    ruleId: string | null;
    manual?: { kind: string; value: number };
}

export interface OrderSupply {
    id: string;
    productId: string;
    label: string;
    quantity: number;
    cost: Cents;
}

export interface OrderCharge {
    label: string;
    amount: Cents;
}

export interface Order {
    id: string;
    reference: string;
    placedAt: string;
    event: { id: string; name: string } | null;
    source: string;
    sourceLabel: string;
    paymentMethod: string | null;
    lines: OrderLine[];
    discounts: OrderDiscount[];
    subtotal: Cents;
    discountTotal: Cents;
    shipping: Cents;
    total: Cents;
    costOfGoods: Cents;
    margin: Cents;
    importedSales: { reference: string }[];
    refundedAt: string | null;
    channelName: string | null;
    channelId: string | null;
    supplies: OrderSupply[];
    suppliesCost: Cents;
    charges: OrderCharge[];
    postage: Cents;
    channelCosts: Cents;
    note: string | null;
    cancelled: boolean;
    refundAtSource: { url: string | null } | null;
}

export interface OrderSummary {
    id: string;
    reference: string;
    placedAt: string;
    eventId: string | null;
    eventName: string | null;
    itemCount: number;
    subtotal: Cents;
    discountTotal: Cents;
    total: Cents;
    source: string;
    sourceLabel: string;
    paymentMethod: string | null;
    externalReferences: string[];
    refundedAt: string | null;
    unidentifiedLines: number;
    channelId: string | null;
    channelName: string | null;
    profit: Cents;
    unknownCosts: number;
    note: string | null;
    cancelled: boolean;
}

export interface OrderCheckItem {
    id: string;
    reference: string;
    placedAt: string;
    source: string;
    sourceLabel: string;
    paymentMethod: string | null;
    total: Cents;
    refunded: boolean;
    checked: boolean;
    lines: { label: string; quantity: number; unidentified: boolean }[];
}

export interface OrderPreview {
    subtotal: Cents;
    discounts: OrderDiscount[];
    discountTotal: Cents;
    total: Cents;
}

export interface PlacedOrder {
    id: string;
    reference: string;
}
