export interface ServiceField {
    name: string;
    label: string;
    secret: boolean;
    required: boolean;
    hint: string | null;
    maxLength: number;
}

export interface ServiceFieldValue {
    value: string | null;
    configured: boolean;
    hint: string | null;
}

export interface ServiceConnection {
    values: Record<string, ServiceFieldValue>;
    salesContext: string;
    unknownItems: string;
    configured: boolean;
    authorized: boolean;
    accountName: string | null;
    itemsToLink: number;
}

export interface Service {
    key: string;
    label: string;
    summary: string;
    instructions: string | null;
    authorizes: boolean;
    exportsCatalogue: boolean;
    importsCatalogue: boolean;
    readsCatalogue: boolean;
    publishesReferences: boolean;
    publishesCatalogue: boolean;
    fields: ServiceField[];
    defaultSalesContext: string;
    defaultUnknownItems: string;
    connection: ServiceConnection | null;
}

export interface CatalogueImportReport {
    service: string;
    label: string;
    itemsRead: number;
    itemsLinked: number;
    productsCreated: number;
    itemsToLink: number;
}

export interface PublishedReferences {
    label: string;
    itemsLinked: number;
    listingsUpdated: number;
}

export interface DescriptionReport {
    label: string;
    read: boolean;
    listings: number;
    described: number;
    notReached: number;
    withoutText: number;
    unlinked: number;
    bundles: number;
}

export interface PublishedCatalogue {
    label: string;
    products: number;
    created: number;
    updated: number;
    retired: number;
    descriptions: DescriptionReport[];
}
