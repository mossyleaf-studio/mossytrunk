import type { Cents } from './cents.ts';

export interface ChannelPriceEntry {
    channelId: string;
    format: string | null;
    price: Cents | null;
}

export interface ProductPayload {
    categoryId: string | null;
    name: string;
    reference: string | null;
    kind: string;
    sellingPrice: Cents | null;
    formatPrices: Record<string, Cents | null>;
    variants: string[];
    lowStockThreshold: number;
    channelPrices: ChannelPriceEntry[];
}

export interface BatchChannelPricePayload {
    channelId: string;
    mode: string;
    price: Cents | null;
    sourceChannelId: string | null;
    adjustment: number;
    adjustmentUnit: string;
}

export interface ProductBatchPayload {
    productIds: string[];
    sellingPrice?: Cents | null;
    changeCategory?: boolean;
    categoryId?: string | null;
    addVariants?: string[];
    removeVariants?: string[];
    lowStockThreshold?: number | null | undefined;
    channelPrice?: BatchChannelPricePayload | null;
    priceSince?: string | null;
    priceFormat?: string | null;
}

export type ProductBatchChanges = Omit<ProductBatchPayload, 'productIds'>;

export interface MoveVariantPayload {
    variant: string | null;
    targetProductId: string | null;
    newProductName: string | null;
    targetVariant: string;
}

export interface DatedPrice {
    price: Cents | null;
    since: string;
}

export interface SellingPricePayload extends DatedPrice {
    format: string | null;
}

export interface DesignChoice {
    designId: string | null;
}

export interface ChannelPricePayload {
    price: number | null;
    custom: boolean;
    format: string | null;
}
