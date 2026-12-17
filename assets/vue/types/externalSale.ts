import type { Cents } from '../composables/cents.ts';

export interface ExternalLine {
    externalRef: string;
    name: string;
    unitPrice: Cents;
    quantity: number;
    variant: string | null;
    category: string | null;
    sku: string | null;
}

export interface ExternalSale {
    id: string;
    reference: string;
    placedAt: string;
    lines: ExternalLine[];
    charged: Cents;
    shipping: Cents;
    paymentMethod: string | null;
    fee: Cents | null;
    cancelledAt: string | null;
}
