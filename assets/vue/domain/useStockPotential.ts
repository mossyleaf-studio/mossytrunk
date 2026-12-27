import { sumCents, type Cents } from './cents.ts';
import type { Product, ProductPotential } from './product.ts';

export function sumPotential(products: Pick<Product, 'potential'>[]): ProductPotential {
    const amounts = (figure: keyof Omit<ProductPotential, 'units'>): Cents => sumCents(products.map((product) => product.potential[figure]));
    return {
        units: products.reduce((total, product) => total + product.potential.units, 0),
        turnover: amounts('turnover'),
        stockCost: amounts('stockCost'),
        urssaf: amounts('urssaf'),
        revenue: amounts('revenue'),
    };
}
