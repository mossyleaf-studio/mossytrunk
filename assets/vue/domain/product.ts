import type { Cents } from './cents.ts';

export interface ProductStockItem {
    variant: string | null;
    onHand: number;
    low: boolean;
    negative: boolean;
}

export interface ProductFormat {
    name: string;
    price: Cents;
    channelPrices: Record<string, Cents>;
}

export interface ProductPriceChange {
    format: string | null;
    price: Cents;
    sinceDay: string;
}

export interface ProductPotential {
    units: number;
    turnover: Cents;
    stockCost: Cents;
    urssaf: Cents;
    revenue: Cents;
}

export interface ProductChoice {
    id: string;
    reference: string;
    displayName: string;
    categoryId: string;
    categoryName: string;
    sellingPrice: Cents;
    variants: string[];
    activeVariants: string[];
    archived: boolean;
    collectionId: string | null;
    collectionName: string | null;
    channelPrices: Record<string, Cents>;
    priceHistory: ProductPriceChange[];
    kind: string;
    formats: ProductFormat[];
}

export interface Product extends ProductChoice {
    name: string;
    buyingPrice: Cents;
    salesYear: number;
    unitsSold: number;
    sales: Cents;
    lowStockThreshold: number;
    onHand: number;
    lowStock: boolean;
    negativeStock: boolean;
    stockUnitCost: Cents;
    stock: ProductStockItem[];
    archivedItself: boolean;
    potential: ProductPotential;
    designVariants: string[] | null;
}

export interface ProductMovement {
    date: string;
    kind: string;
    variant: string | null;
    quantity: number;
    cost: Cents;
    link: string | null;
    label: string | null;
}

export interface ProductPriceHistoryEntry {
    id: string;
    format: string | null;
    price: Cents;
    since: string;
    sinceDay: string;
}

export interface ProductPriceRow {
    format: string | null;
    suffix: string;
    price: number;
    margin: number | null;
    history: ProductPriceHistoryEntry[];
}

export interface ProductDetail {
    product: Product;
    unitsSoldEver: number;
    movements: ProductMovement[];
    priceHistory: ProductPriceHistoryEntry[];
    design: { id: string; name: string } | null;
}

export interface StockLot {
    id: string;
    receivedAt: string;
    origin: string;
    sourceId: string | null;
    quantity: number;
    remaining: number;
    totalCost: Cents;
    unitCost: Cents;
}

export interface StockHistoryItem extends ProductStockItem {
    remainingValue: Cents;
    lots: StockLot[];
}

export interface Category {
    id: string;
    name: string;
    code: string;
    color: string;
    variants: string[];
    prefixesNames: boolean;
    archivedVariants: string[];
    archived: boolean;
    usualPrices: Record<string, Cents>;
}

export const activeOf = <P extends Pick<Product, 'archived'>>(products: P[]): P[] => products.filter((product) => !product.archived);

export const articlesOf = <P extends Pick<Product, 'kind'>>(products: P[]): P[] => products.filter((product) => product.kind !== 'supply');

export const suppliesOf = <P extends Pick<Product, 'kind'>>(products: P[]): P[] => products.filter((product) => product.kind === 'supply');
