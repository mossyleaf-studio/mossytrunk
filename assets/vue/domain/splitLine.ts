import type { OrderLine } from './order.ts';
import type { RequestedLine } from './orderPayload.ts';
import type { ProductChoice } from './product.ts';
import { priceOn } from './useChannelPrices.ts';

export const settleableWith = <L extends Pick<OrderLine, 'id' | 'productId' | 'outsideCatalogue'>>(lines: L[], lineId: string): L[] => lines
    .filter((line) => line.productId === null && !line.outsideCatalogue && line.id !== lineId);

export const amountPaid = (line: { total: number }, others: { id: string; total: number }[], alongWith: string[]): number => others
    .filter((other) => alongWith.includes(other.id))
    .reduce((sum, other) => sum + other.total, line.total);

type Priced = Pick<ProductChoice, 'id' | 'sellingPrice' | 'formats' | 'channelPrices'>;

export const linePrice = (product: Priced | undefined, variant: string | null): number => (product ? priceOn(product, null, variant) : 0);

export const worthOf = (lines: RequestedLine[], products: Priced[]): number => lines
    .reduce((sum, line) => sum + linePrice(products.find((product) => product.id === line.productId), line.variant) * line.quantity, 0);
