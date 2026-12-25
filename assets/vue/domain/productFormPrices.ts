import { present } from './present.ts';
import type { Cents } from './cents.ts';
import type { SalesChannel } from './channel.ts';
import type { Category, Product } from './product.ts';
import type { ProductPayload } from './productPayload.ts';
import { otherChannelsOf } from './useChannelPrices.ts';
import { hasFormat, sameVariant } from './variantLabel.ts';

type ChannelPrices = Record<string, Cents | null>;
type Channel = Pick<SalesChannel, 'id' | 'main'>;

export interface PricedForm {
    kind: string;
    sellingPrice: Cents | null | undefined;
    formatPrices: Record<string, Cents | null | undefined>;
    variants: string[];
    channelPrices: Record<string, ChannelPrices>;
}

export interface PriceContext {
    form: PricedForm;
    product: Pick<Product, 'sellingPrice' | 'formats'> | null;
    category: Pick<Category, 'usualPrices'> | null;
    formats: string[];
    channels: Channel[];
}

const pricedFormatsOf = ({ form, formats }: PriceContext): string[] => (form.kind === 'supply'
    ? []
    : formats.filter((format) => form.variants.some((variant) => hasFormat(variant, format))));

const usualPrice = ({ category }: PriceContext, format: string) => Object.entries(category?.usualPrices ?? {}).find(([name]) => sameVariant(name, format))?.[1];

const sellingPriceOf = (context: PriceContext): Cents | null => (context.form.sellingPrice === undefined ? usualPrice(context, '') ?? null : context.form.sellingPrice);

function formatPriceOf(context: PriceContext, format: string): Cents | null {
    const typed = context.form.formatPrices[format];
    if (typed !== undefined) return typed;
    const held = context.product?.formats.find((candidate) => sameVariant(candidate.name, format))?.price;
    return held ?? usualPrice(context, format) ?? sellingPriceOf(context) ?? context.product?.sellingPrice ?? null;
}

export function formPriceRows(context: PriceContext) {
    if (context.form.kind === 'supply') return [];
    const formats = pricedFormatsOf(context);
    const others = otherChannelsOf(context.channels).length;
    return (formats.length ? formats : [null]).map((format, row) => ({
        format,
        key: format ?? '',
        price: format === null ? sellingPriceOf(context) : formatPriceOf(context, format),
        first: row * others,
    }));
}

function carriedKey({ product }: PriceContext, key: string): string {
    const held = product?.formats;
    if (!held) return key;
    if (!held.length) return '';
    return key === '' ? present([...held].sort((a, b) => a.price - b.price)[0]).name : key;
}

const channelPricesOf = (context: PriceContext, key: string): ChannelPrices | undefined => context.form.channelPrices[key] ?? context.form.channelPrices[carriedKey(context, key)];

export const channelPriceOf = (context: PriceContext, key: string, channelId: string): Cents | null => channelPricesOf(context, key)?.[channelId] ?? null;

export const channelPricesWith = (context: PriceContext, key: string, channelId: string, price: Cents | null): ChannelPrices => ({ ...channelPricesOf(context, key), [channelId]: price });

export function pricePayload(context: PriceContext): Pick<ProductPayload, 'sellingPrice' | 'formatPrices' | 'channelPrices'> {
    const supply = context.form.kind === 'supply';
    const formats = pricedFormatsOf(context);
    return {
        sellingPrice: supply || formats.length ? null : sellingPriceOf(context),
        formatPrices: Object.fromEntries(formats.map((format) => [format, formatPriceOf(context, format)])),
        channelPrices: formPriceRows(context).flatMap(({ format, key }) => otherChannelsOf(context.channels).map((channel) => ({ channelId: channel.id, format, price: channelPriceOf(context, key, channel.id) }))),
    };
}
