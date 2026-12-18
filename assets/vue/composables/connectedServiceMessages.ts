import { t } from '../i18n/index.js';
import type { ImportReport } from '../types/serviceImport.ts';
import type { CatalogueImportReport, DescriptionReport, PublishedCatalogue, PublishedReferences, Service } from '../types/service.ts';

const CONNECTION_OUTCOMES: Record<string, 'success' | 'error'> = {
    connected: 'success',
    refused: 'error',
    error: 'error',
    unavailable: 'error',
};

export function connectionOutcome(outcome: string | null, label?: string | null) {
    const tone = outcome === null ? undefined : CONNECTION_OUTCOMES[outcome];
    if (!tone) return null;
    return { tone, message: t(`settings.services.outcome.${outcome}`, { label: label ?? t('settings.services.someService') }) };
}

export function catalogueImportedMessage(service: Pick<Service, 'label'>, report: Pick<CatalogueImportReport, 'itemsRead' | 'itemsLinked' | 'productsCreated' | 'itemsToLink'>) {
    return [
        t('settings.connected.catalogueImported', { label: service.label, linked: report.itemsLinked, read: report.itemsRead }, report.itemsLinked),
        report.productsCreated > 0 ? t('settings.connected.catalogueCreated', report.productsCreated) : '',
        report.itemsToLink > 0 ? t('settings.connected.catalogueToLink', report.itemsToLink) : '',
    ].filter(Boolean).join(' ');
}

export function referencesPublishedMessage(service: Pick<Service, 'label'>, published: Pick<PublishedReferences, 'itemsLinked' | 'listingsUpdated'>) {
    return t('settings.connected.referencesPublished', { label: service.label, linked: published.itemsLinked, updated: published.listingsUpdated }, published.listingsUpdated);
}

export function cataloguePublishedMessage({ sales, catalogue }: { sales: Pick<ImportReport, 'ordersWaitingForItems' | 'ordersWithoutEvent' | 'ordersImported' | 'productsCreated'>; catalogue: PublishedCatalogue }) {
    const notImported = sales.ordersWaitingForItems + sales.ordersWithoutEvent;
    const changes = [
        t('settings.connected.catalogueNew', catalogue.created),
        t('settings.connected.catalogueUpdated', catalogue.updated),
        t('settings.connected.catalogueRetired', catalogue.retired),
    ];
    return [
        t('settings.connected.cataloguePublished', { label: catalogue.label, changes: changes.join(', ') }),
        catalogue.created > 0 ? t('settings.connected.catalogueNewHidden', { label: catalogue.label }) : '',
        sales.ordersImported > 0 ? t('settings.connected.catalogueSalesImported', sales.ordersImported) : '',
        sales.productsCreated > 0 ? t('settings.connected.catalogueSalesProductsCreated', sales.productsCreated) : '',
        notImported > 0 ? t('settings.connected.catalogueSalesNotImported', notImported) : '',
        ...catalogue.descriptions.map((report) => descriptionsMessage(report, catalogue.products)),
    ].filter(Boolean).join(' ');
}

function descriptionsMessage(report: DescriptionReport, total: number) {
    if (!report.read) {
        return t('settings.connected.descriptionsUnread', { label: report.label });
    }
    const read = t('settings.connected.descriptionsRead', {
        label: report.label,
        listings: t('settings.connected.descriptionsListings', report.listings),
        products: t('settings.connected.descriptionsProducts', report.described),
        total,
    });
    const reasons = ([
        ['descriptionsNotReached', report.notReached],
        ['descriptionsWithoutText', report.withoutText],
        ['descriptionsUnlinked', report.unlinked],
        ['descriptionsBundles', report.bundles],
    ] as const).filter(([, count]) => count > 0).map(([key, count]) => t(`settings.connected.${key}`, count));
    return report.described < total && reasons.length > 0
        ? `${read} ${t('settings.connected.descriptionsGap', { reasons: reasons.join(', ') })}`
        : read;
}
