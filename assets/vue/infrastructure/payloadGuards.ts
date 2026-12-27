import type { ArtistAuthorOverview } from '../domain/accounting.ts';
import type { Commission, CommissionSummary } from '../domain/commission.ts';
import type { Order, OrderSummary } from '../domain/order.ts';
import type { Product, ProductChoice, ProductDetail, StockHistoryItem } from '../domain/product.ts';
import type { SupplierOrder } from '../domain/supplierOrder.ts';
import type { ApiError } from './http.ts';

type Guard<T> = (data: unknown) => data is T;
type Fields = Record<string, unknown>;

export const isFields = (data: unknown): data is Fields => typeof data === 'object' && data !== null && !Array.isArray(data);

export const hasFieldErrors = (error: unknown): error is ApiError => isFields(error) && isFields(error['fieldErrors']);

const hasAmounts = (data: Fields, keys: string[]): boolean => keys.every((key) => Number.isInteger(data[key]));

const hasTexts = (data: Fields, keys: string[]): boolean => keys.every((key) => typeof data[key] === 'string');

const listOf = <T>(guard: Guard<T>): Guard<T[]> => (data): data is T[] => Array.isArray(data) && data.every(guard);

const itemsOf = (data: Fields, key: string, keys: string[]): boolean => {
    const items = data[key];
    return Array.isArray(items) && items.every((item) => isFields(item) && hasAmounts(item, keys));
};

const isOrderSummary: Guard<OrderSummary> = (data): data is OrderSummary => isFields(data)
    && hasTexts(data, ['id', 'reference'])
    && hasAmounts(data, ['subtotal', 'discountTotal', 'total', 'profit', 'unknownCosts', 'unidentifiedLines']);

export const isOrderSummaries = listOf(isOrderSummary);

export const isOrder: Guard<Order> = (data): data is Order => isFields(data)
    && hasTexts(data, ['id', 'reference'])
    && hasAmounts(data, ['subtotal', 'discountTotal', 'shipping', 'total', 'costOfGoods', 'margin'])
    && itemsOf(data, 'lines', ['quantity', 'unitPrice', 'total', 'unitCost', 'cost'])
    && itemsOf(data, 'discounts', ['amount']);

const isProduct: Guard<Product> = (data): data is Product => isFields(data)
    && hasTexts(data, ['id'])
    && hasAmounts(data, ['sellingPrice', 'buyingPrice', 'sales', 'stockUnitCost', 'onHand'])
    && itemsOf(data, 'stock', ['onHand'])
    && itemsOf(data, 'formats', ['price']);

export const isProducts = listOf(isProduct);

const isProductChoice: Guard<ProductChoice> = (data): data is ProductChoice => isFields(data)
    && hasTexts(data, ['id', 'displayName'])
    && hasAmounts(data, ['sellingPrice'])
    && Array.isArray(data['variants'])
    && Array.isArray(data['activeVariants'])
    && itemsOf(data, 'formats', ['price'])
    && itemsOf(data, 'priceHistory', ['price']);

export const isProductChoices = listOf(isProductChoice);

export const isProductDetail: Guard<ProductDetail> = (data): data is ProductDetail => isFields(data) && isProduct(data['product']);

const isStockHistoryItem: Guard<StockHistoryItem> = (data): data is StockHistoryItem => isFields(data)
    && hasAmounts(data, ['onHand', 'remainingValue'])
    && itemsOf(data, 'lots', ['quantity', 'remaining', 'totalCost', 'unitCost']);

export const isStockHistory = listOf(isStockHistoryItem);

export const isSupplierOrder: Guard<SupplierOrder> = (data): data is SupplierOrder => isFields(data)
    && hasTexts(data, ['id', 'reference'])
    && hasAmounts(data, ['subtotal', 'discount', 'deliveryFees', 'total', 'totalInEuros'])
    && itemsOf(data, 'lines', ['totalPrice', 'landedCost']);

export const isSupplierOrders = listOf(isSupplierOrder);

const isCommissionSummary: Guard<CommissionSummary> = (data): data is CommissionSummary => isFields(data)
    && hasTexts(data, ['id', 'date', 'title', 'customerName'])
    && hasAmounts(data, ['total']);

export const isCommissionSummaries = listOf(isCommissionSummary);

export const isCommission: Guard<Commission> = (data): data is Commission => isFields(data)
    && hasTexts(data, ['id', 'date', 'title'])
    && hasAmounts(data, ['total'])
    && itemsOf(data, 'lines', ['quantity', 'unitPrice', 'total'])
    && Array.isArray(data['documents'])
    && data['documents'].every((kind) => kind === 'quote' || kind === 'invoice');

export const isArtistAuthorOverview: Guard<ArtistAuthorOverview> = (data): data is ArtistAuthorOverview => isFields(data)
    && Array.isArray(data['years'])
    && data['years'].every((year) => isFields(year) && hasAmounts(year, ['year', 'income', 'contribution']) && itemsOf(year, 'commissions', ['total']));
