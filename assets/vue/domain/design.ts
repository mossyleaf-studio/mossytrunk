import type { Cents } from './cents.ts';
import type { Category } from './product.ts';

export interface Rendition {
    id: string;
    category: { id: string; name: string; prefixesNames: boolean };
    productName: string;
    displayName: string;
    sellingPrice: Cents;
    formats: Array<{ name: string; price: Cents }>;
    productId: string | null;
}

export interface Design {
    id: string;
    name: string;
    notes: string | null;
    status: 'in_progress' | 'validated';
    current: boolean;
    readyToValidate: boolean;
    collection: { id: string; name: string } | null;
    validatedAt: string | null;
    variants: string[];
    archivedVariants: string[];
    renditions: Rendition[];
}

export interface DesignCollection {
    id: string;
    name: string;
    description: string | null;
    current: boolean;
    validated: boolean;
    readyToValidate: boolean;
    designs: Design[];
}

export interface DesignBoard {
    collections: DesignCollection[];
    standalone: Design[];
}

export interface Validation {
    productsCreated: number;
}

export interface DesignPayload {
    name: string;
    collectionId: string | null;
    notes: string | null;
    categoryIds?: string[];
    variants?: string[];
}

export interface CollectionPayload {
    name: string;
    description?: string | null;
}

export interface RenditionPayload {
    productName: string;
    formatPrices: Record<string, Cents | null>;
}

export const isValidated = (design: Design | null) => design?.status === 'validated';
export const pendingRenditions = (design: Design | null): Rendition[] => design?.renditions.filter((rendition) => !rendition.productId) ?? [];
export const hasProducts = (design: Design | null) => design?.renditions.some((rendition) => rendition.productId) ?? false;
export const offeredVariants = (design: Design | null) => design?.variants.filter((variant) => !design.archivedVariants.includes(variant)) ?? [];
export const categoriesToDecline = (design: Design | null, categories: Category[]) =>
    categories.filter((category) => !design?.renditions.some((rendition) => rendition.category.id === category.id));

export const designsOf = (board: DesignBoard | null | undefined): Design[] => [...(board?.collections.flatMap((collection) => collection.designs) ?? []), ...(board?.standalone ?? [])];
