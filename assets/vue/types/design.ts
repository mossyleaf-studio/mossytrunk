import type { Cents } from '../composables/cents.ts';

export interface Gabarit {
    id: string;
    name: string;
    typeId: string;
    typeName: string;
    sellingPrice: Cents;
    variants: string[];
    adaptations: string[];
}

export interface Declination {
    id: string;
    gabarit: { id: string; name: string; typeId: string; typeName: string; prefixesNames: boolean };
    productName: string;
    displayName: string;
    sellingPrice: Cents;
    variants: string[];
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
    declinations: Declination[];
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
