import type { Cents } from '../composables/cents.ts';

export interface Format {
    id: string;
    name: string;
    categoryId: string;
    categoryName: string;
    sellingPrice: Cents;
    adaptations: string[];
}

export interface Rendition {
    id: string;
    format: { id: string; name: string; categoryId: string; categoryName: string; prefixesNames: boolean };
    productName: string;
    displayName: string;
    sellingPrice: Cents;
    adaptations: string[];
    doneAdaptations: string[];
    ready: boolean;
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
    adaptationsDone: number;
    adaptationsTotal: number;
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
