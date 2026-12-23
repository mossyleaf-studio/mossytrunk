import type { Cents } from '../composables/cents.ts';

export interface RecapFigures {
    quantity: number;
    sales: Cents;
    cost: Cents;
    unknownCost: boolean;
}

export interface RecapVariant extends RecapFigures {
    variant: string;
}

export interface RecapProduct extends RecapFigures {
    name: string;
    outsideCatalogue: boolean;
    variants: RecapVariant[];
}

export interface RecapCategory extends RecapFigures {
    category: string | null;
    products: RecapProduct[];
}

export interface EventReport {
    orders: {
        count: number;
        grossSales: Cents;
        discounts: Cents;
        turnover: Cents;
        costOfGoods: Cents;
        groups: RecapCategory[];
    };
    expenses: {
        items: { label: string; amount: Cents; sharedBy: number }[];
        total: Cents;
    };
    urssaf: { rate: number; base: Cents; amount: Cents };
    total: {
        turnover: Cents;
        costOfGoods: Cents;
        supplies: Cents;
        consumedSupplies: Cents;
        channelCosts: Cents;
        expenses: Cents;
        donations: Cents;
        urssaf: Cents;
        result: Cents;
    };
}
