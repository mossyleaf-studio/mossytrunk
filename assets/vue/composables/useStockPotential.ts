import type { Product, ProductPotential } from '../types/product.ts';

const FIGURES = ['units', 'turnover', 'stockCost', 'urssaf', 'revenue'] as const;

export const sumPotential = (products: Pick<Product, 'potential'>[]): ProductPotential => Object.fromEntries(FIGURES.map((figure) => [figure, products.reduce((sum, product) => sum + (product.potential?.[figure] ?? 0), 0)])) as unknown as ProductPotential;
