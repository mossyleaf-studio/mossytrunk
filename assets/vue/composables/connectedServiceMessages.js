import { t } from '../i18n/index.js';

const CONNECTION_OUTCOMES = {
    connected: 'success',
    refused: 'error',
    error: 'error',
    unavailable: 'error',
};

export function connectionOutcome(outcome, label) {
    const tone = CONNECTION_OUTCOMES[outcome];
    if (!tone) return null;
    return { tone, message: t(`settings.services.outcome.${outcome}`, { label: label ?? t('settings.services.someService') }) };
}

export function catalogueImportedMessage(service, report) {
    return [
        t('settings.connected.catalogueImported', { label: service.label, linked: report.itemsLinked, read: report.itemsRead }, report.itemsLinked),
        report.productsCreated > 0 ? t('settings.connected.catalogueCreated', report.productsCreated) : '',
        report.itemsToLink > 0 ? t('settings.connected.catalogueToLink', report.itemsToLink) : '',
    ].filter(Boolean).join(' ');
}

export function referencesPublishedMessage(service, published) {
    return t('settings.connected.referencesPublished', { label: service.label, linked: published.itemsLinked, updated: published.listingsUpdated }, published.listingsUpdated);
}

export function cataloguePublishedMessage({ sales, catalogue }) {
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

function descriptionsMessage(report, total) {
    if (!report.read) {
        return t('settings.connected.descriptionsUnread', { label: report.label });
    }
    const read = t('settings.connected.descriptionsRead', {
        label: report.label,
        listings: t('settings.connected.descriptionsListings', report.listings),
        products: t('settings.connected.descriptionsProducts', report.described),
        total,
    });
    const reasons = [
        ['descriptionsNotReached', report.notReached],
        ['descriptionsWithoutText', report.withoutText],
        ['descriptionsUnlinked', report.unlinked],
        ['descriptionsBundles', report.bundles],
    ].filter(([, count]) => count > 0).map(([key, count]) => t(`settings.connected.${key}`, count));
    return report.described < total && reasons.length > 0
        ? `${read} ${t('settings.connected.descriptionsGap', { reasons: reasons.join(', ') })}`
        : read;
}
