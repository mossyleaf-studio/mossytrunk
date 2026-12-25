import type { SalesChannel } from './channel.ts';
import type { ProductFormat } from './product.ts';
import { prorate, toCents, type Cents } from './cents.ts';
import { hasFormat } from './variantLabel.ts';
import { sameVariant } from './variantLabel.ts';

export const UNCHANGED = '__unchanged__';

export const CHANNEL_PRICE_MODES = { fixed: 'fixed', derived: 'derived', sellingPrice: 'selling_price' };
export const ADJUSTMENT_UNITS = { cents: 'cents', percent: 'percent' };

type PricedProduct<V extends number = number> = { sellingPrice: V; channelPrices?: Record<string, V>; formats?: ProductFormat[] };
type Channel = Pick<SalesChannel, 'id' | 'main'>;

export interface ChannelPriceChange {
    target: string;
    mode: string;
    price: Cents | null;
    source: string | null;
    adjustment: number;
    unit: string;
}

export const formatOf = (product: PricedProduct, variant?: string | null): ProductFormat | null => (variant ? product.formats?.find((format) => hasFormat(variant, format.name)) ?? null : null);

const pricedPart = <V extends number>(product: PricedProduct<V>, variant?: string | null): { price: V | Cents; channelPrices?: Record<string, V | Cents> | undefined } => formatOf(product, variant) ?? { price: product.sellingPrice, channelPrices: product.channelPrices };

export const ownPriceOn = <V extends number>(product: PricedProduct<V>, channel: Channel, variant?: string | null): V | Cents | null => (channel.main ? null : pricedPart(product, variant).channelPrices?.[channel.id] ?? null);

export const priceOn = <V extends number>(product: PricedProduct<V>, channel?: Channel | null, variant?: string | null): V | Cents => (channel ? ownPriceOn(product, channel, variant) : null) ?? pricedPart(product, variant).price;

export const severalPrices = (product: PricedProduct): boolean => new Set(product.formats?.map((format) => format.price)).size > 1;

export const NO_FORMAT = '__none__';

export function priceFormatsOf(products: PricedProduct[]): string[] {
    const names = products.flatMap((product) => (product.formats?.length ? product.formats.map((format) => format.name) : [NO_FORMAT]));
    return names.filter((name, index) => names.findIndex((other) => sameVariant(other, name)) === index);
}

export const concernedBy = <P extends PricedProduct>(products: P[], format: string): P[] => products.filter((product) => (format === NO_FORMAT
    ? !product.formats?.length
    : product.formats?.some((held) => sameVariant(held.name, format))));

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
    const adjustment = change.mode === CHANNEL_PRICE_MODES.derived ? adjustmentOf(change) : 0;
    return {
        channelId: change.target,
        mode: change.mode,
        price: change.mode === CHANNEL_PRICE_MODES.fixed ? change.price : null,
        sourceChannelId: change.mode === CHANNEL_PRICE_MODES.derived ? change.source : null,
        adjustment: change.unit === ADJUSTMENT_UNITS.cents ? toCents(adjustment) : adjustment,
        adjustmentUnit: change.unit,
    };
}

export function previewChannelPrice(product: PricedProduct, change: ChannelPriceChange, source?: Channel | null, format?: string | null): number | null {
    if (change.mode === CHANNEL_PRICE_MODES.sellingPrice) return priceOn(product, null, format);
    if (change.mode === CHANNEL_PRICE_MODES.fixed) return change.price;
    const base = priceOn(product, source, format);
    const adjustment = adjustmentOf(change);
    return change.unit === ADJUSTMENT_UNITS.percent
        ? base + prorate(base, toCents(adjustment), 10_000)
        : base + toCents(adjustment);
}
