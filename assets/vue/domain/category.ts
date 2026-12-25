import type { Cents } from './cents.ts';
import type { Category } from './product.ts';

export interface CategoryPayload {
    name: string;
    color: string;
    code: string | null;
    variants: string[];
    prefixesNames: boolean;
    usualPrices: Record<string, Cents>;
}

export interface CategoryChangesPayload extends CategoryPayload {
    archivedVariants: string[];
}

export interface VariantRenamingPayload {
    from: string;
    to: string;
}

export const newCategory = (name: string, color: string): CategoryPayload => ({ name, color, code: null, variants: [], prefixesNames: true, usualPrices: {} });

const categoryOf = (categories: Category[], categoryId: string | null | undefined) => categories.find((category) => category.id === categoryId);

export const allVariantsOf = (categories: Category[], categoryId: string | null | undefined): string[] => categoryOf(categories, categoryId)?.variants ?? [];

export const variantsOf = (categories: Category[], categoryId: string | null | undefined): string[] =>
    allVariantsOf(categories, categoryId).filter((variant) => !categoryOf(categories, categoryId)?.archivedVariants.includes(variant));
