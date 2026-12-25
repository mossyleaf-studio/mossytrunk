export interface ImportReport {
    service: string;
    label: string;
    ordersImported: number;
    ordersAlreadyImported: number;
    productsCreated: number;
    categoriesCreated: number;
    ordersWithoutEvent: number;
    datesWithoutEvent: string[];
    ordersWaitingForItems: number;
    itemsToLink: number;
    salesWithoutItems: number;
    linksDropped: number;
    feesUpdated: number;
    ordersCancelled: number;
    salesUnreadable: number;
    unreadableReferences: string[];
    leftOut: string[];
    refused: RefusedSale[];
}

export interface RefusedSale {
    reference: string;
    placedAt: string;
    reason: string;
}

export interface ExternalItemComponent {
    productId: string;
    name: string;
    variant: string | null;
    quantity: number;
}

export interface ExternalItem {
    id: string;
    externalRef: string;
    label: string;
    variation: string | null;
    components: ExternalItemComponent[];
    outsideCatalogue: boolean;
    seenAt: string;
}

export interface LinkedLine {
    productId: string;
    variant: string | null;
    quantity: number;
}

export function isToLink(item: Pick<ExternalItem, 'components' | 'outsideCatalogue'>): boolean {
    return item.components.length === 0 && !item.outsideCatalogue;
}
