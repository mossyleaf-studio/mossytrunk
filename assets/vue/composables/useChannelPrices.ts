import type { SalesChannel } from '../types/channel.ts';
import { prorate, toCents } from './cents.ts';

export const UNCHANGED = '__unchanged__';

export const CHANNEL_PRICE_MODES = { fixed: 'fixed', derived: 'derived', sellingPrice: 'selling_price' };
export const ADJUSTMENT_UNITS = { cents: 'cents', percent: 'percent' };

type PricedProduct = { sellingPrice: number; channelPrices?: Record<string, number> };
type Channel = Pick<SalesChannel, 'id' | 'main'>;

export interface ChannelPriceChange {
    target: string;
    mode: string;
    price: number | null;
    source: string | null;
    adjustment: number;
    unit: string;
}

export const ownPriceOn = (product: PricedProduct, channel: Channel): number | null => (channel.main ? null : product.channelPrices?.[channel.id] ?? null);

export const priceOn = (product: PricedProduct, channel?: Channel | null): number => (channel ? ownPriceOn(product, channel) ?? product.sellingPrice : product.sellingPrice);

export const mainChannelOf = <C extends Channel>(channels: C[]): C | null => channels.find((channel) => channel.main) ?? null;
export const otherChannelsOf = <C extends Channel>(channels: C[]): C[] => channels.filter((channel) => !channel.main);

export const emptyChannelPriceChange = (): ChannelPriceChange => ({
    target: UNCHANGED,
    mode: CHANNEL_PRICE_MODES.fixed,
    price: null,
    source: null,
    adjustment: 0,
    unit: ADJUSTMENT_UNITS.percent,
});

const adjustmentOf = (change: ChannelPriceChange): number => (Number.isFinite(change.adjustment) ? change.adjustment : 0);

export function channelPriceChangePayload(change: ChannelPriceChange) {
    if (change.target === UNCHANGED) return null;
    const adjustment = adjustmentOf(change);
    return {
        channelId: change.target,
        mode: change.mode,
        price: change.mode === CHANNEL_PRICE_MODES.fixed ? change.price : null,
        sourceChannelId: change.mode === CHANNEL_PRICE_MODES.derived ? change.source : null,
        adjustment: change.unit === ADJUSTMENT_UNITS.cents ? toCents(adjustment) : adjustment,
        adjustmentUnit: change.unit,
    };
}

export function previewChannelPrice(product: PricedProduct, change: ChannelPriceChange, source?: Channel | null): number | null {
    if (change.mode === CHANNEL_PRICE_MODES.sellingPrice) return product.sellingPrice;
    if (change.mode === CHANNEL_PRICE_MODES.fixed) return change.price;
    const base = priceOn(product, source);
    const adjustment = adjustmentOf(change);
    return change.unit === ADJUSTMENT_UNITS.percent
        ? base + prorate(base, toCents(adjustment), 10_000)
        : base + toCents(adjustment);
}
