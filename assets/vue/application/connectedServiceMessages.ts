import { t } from '../i18n/index.js';
import type { ImportReport } from '../domain/serviceImport.ts';
import type { CatalogueImportReport, PublishedCatalogue, PublishedReferences, Service } from '../domain/service.ts';

const CONNECTION_OUTCOMES: Record<string, 'success' | 'error'> = {
    connected: 'success',
    refused: 'error',
    error: 'error',
    unavailable: 'error',
};

export function connectionOutcome(outcome: string | null, label?: string | null) {
    const tone = outcome !== null && Object.hasOwn(CONNECTION_OUTCOMES, outcome) ? CONNECTION_OUTCOMES[outcome] : undefined;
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

export function catalogueUnprotectedMessage(sales: Pick<ImportReport, 'salesUnreadable' | 'unreadableReferences'>) {
    const unprotected = sales.salesUnreadable - sales.unreadableReferences.length;
    return unprotected > 0 ? t('settings.connected.catalogueSalesUnprotected', unprotected) : '';
}

export function cataloguePublishedMessage({ sales, catalogue }: { sales: Pick<ImportReport, 'leftOut' | 'ordersImported' | 'productsCreated'>; catalogue: PublishedCatalogue }) {
    const notImported = sales.leftOut.length;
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
    ].filter(Boolean).join(' ');
}
