import type { Product, ProductDetail, ProductPriceRow } from './product.ts';
import { priceOn } from './useChannelPrices.ts';
import { sameVariant } from './variantLabel.ts';

type PricedDetail = Pick<ProductDetail, 'priceHistory'> & { product: Pick<Product, 'kind' | 'sellingPrice' | 'stockUnitCost' | 'formats' | 'channelPrices'> };

export function priceRowsOf(detail: PricedDetail | null): ProductPriceRow[] {
    const product = detail?.product;
    if (!product || product.kind === 'supply') return [];
    return (product.formats.length ? product.formats.map((format) => format.name) : [null]).map((format) => {
        const price = priceOn(product, null, format);
        return {
            format,
            suffix: format ? ` — ${format}` : '',
            price,
            margin: product.stockUnitCost > 0 ? price - product.stockUnitCost : null,
            history: detail.priceHistory.filter((change) => sameVariant(change.format ?? '', format ?? '')),
        };
    });
}
