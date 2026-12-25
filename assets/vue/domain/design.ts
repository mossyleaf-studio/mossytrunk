import type { Cents } from './cents.ts';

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

export const designsOf = (board: DesignBoard | null | undefined): Design[] => [...(board?.collections.flatMap((collection) => collection.designs) ?? []), ...(board?.standalone ?? [])];
