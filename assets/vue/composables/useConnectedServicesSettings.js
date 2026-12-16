import { computed, onMounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { useImport } from './useImport.js';
import { useProducts } from './useProducts.js';
import { takeQuery } from './useQueryState.js';
import { useServices } from './useServices.js';
import { useToast } from './useToast.js';
import { intlLocale } from '../i18n/locale.js';

const CONNECTION_OUTCOMES = {
    connected: 'success',
    refused: 'error',
    error: 'error',
    unavailable: 'error',
};

export function useConnectedServicesSettings() {
    const { t } = useI18n();
    const services = useServices();
    const toast = useToast();
    const { articles: products, load: loadProducts } = useProducts();
    const importers = shallowRef([]);
    const importerOf = (service) => importers.value.find((importer) => importer.service.key === service.key);
    const importingSales = computed(() => importers.value.find((importer) => importer.importing.value)?.service.key ?? null);
    const linking = shallowRef(null);
    const linkerOpen = computed({
        get: () => linking.value !== null,
        set: (open) => { if (!open) linking.value = null; },
    });
    const modalOpen = ref(false);
    const editing = ref(null);
    const allAdded = computed(() => services.services.value.every((service) => service.connection));
    const available = computed(() => new Intl.ListFormat(intlLocale(), { type: 'disjunction' }).format(services.services.value.map((service) => service.label)));
    const importingCatalogue = ref(null);
    const publishingCatalogue = ref(null);

    async function loadServices() {
        await services.load();
        importers.value = services.added.value.map(useImport);
        await Promise.all(importers.value.map((importer) => importer.loadItems()));
    }

    async function importSales(service) {
        const importer = importerOf(service);
        if (await importer.run(toast.success)) {
            await Promise.all([services.load(), loadProducts()]);
        }
        return importer;
    }

    async function reimport(importer) {
        await importSales(importer.service);
        if (importer.unlinked.value.length === 0) {
            linking.value = null;
        }
    }

    async function onItemLinked(importer, item) {
        toast.success(t('settings.connected.itemLinked', { label: item.label }));
        await Promise.all([importer.loadItems(), services.load()]);
    }

    function openAdd() {
        editing.value = null;
        modalOpen.value = true;
    }

    function openEdit(service) {
        editing.value = service;
        modalOpen.value = true;
    }

    async function onSaved(service, added) {
        toast.success(t(added ? 'settings.services.added' : 'settings.services.updated', { label: service.label }));
        await loadServices();
    }

    async function run(action, message) {
        await toast.attempt(action, message);
        await loadServices();
    }

    async function onImportCatalogue(service, importing) {
        importingCatalogue.value = service.key;
        await toast.attempt(async () => {
            const report = await importing();
            toast.success([
                t('settings.connected.catalogueImported', { label: service.label, linked: report.itemsLinked, read: report.itemsRead }, report.itemsLinked),
                report.productsCreated > 0 ? t('settings.connected.catalogueCreated', report.productsCreated) : '',
                report.itemsToLink > 0 ? t('settings.connected.catalogueToLink', report.itemsToLink) : '',
            ].filter(Boolean).join(' '));
        });
        importingCatalogue.value = null;
        await Promise.all([importerOf(service)?.loadItems(), services.load(), loadProducts()]);
    }

    const onPublishReferences = (service) => toast.attempt(async () => {
        const published = await services.publishReferences(service.key);
        toast.success(t('settings.connected.referencesPublished', { label: service.label, linked: published.itemsLinked, updated: published.listingsUpdated }, published.listingsUpdated));
    });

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

    async function onPublishCatalogue(service) {
        publishingCatalogue.value = service.key;
        await toast.attempt(async () => {
            const { sales, catalogue } = await services.publishCatalogue(service.key);
            const notImported = sales.ordersWaitingForItems + sales.ordersWithoutEvent;
            const changes = [
                t('settings.connected.catalogueNew', catalogue.created),
                t('settings.connected.catalogueUpdated', catalogue.updated),
                t('settings.connected.catalogueRetired', catalogue.retired),
            ];
            toast.success([
                t('settings.connected.cataloguePublished', { label: catalogue.label, changes: changes.join(', ') }),
                catalogue.created > 0 ? t('settings.connected.catalogueNewHidden', { label: catalogue.label }) : '',
                sales.ordersImported > 0 ? t('settings.connected.catalogueSalesImported', sales.ordersImported) : '',
                sales.productsCreated > 0 ? t('settings.connected.catalogueSalesProductsCreated', sales.productsCreated) : '',
                notImported > 0 ? t('settings.connected.catalogueSalesNotImported', notImported) : '',
                ...catalogue.descriptions.map((report) => descriptionsMessage(report, catalogue.products)),
            ].filter(Boolean).join(' '));
        });
        publishingCatalogue.value = null;
        await Promise.all([importerOf(service)?.loadItems(), services.load(), loadProducts()]);
    }

    function announceConnectionOutcome() {
        const outcome = takeQuery('connection');
        const serviceKey = takeQuery('service');
        const tone = CONNECTION_OUTCOMES[outcome];
        if (!tone) return;
        const service = services.services.value.find((candidate) => candidate.key === serviceKey);
        toast[tone](t(`settings.services.outcome.${outcome}`, { label: service?.label ?? t('settings.services.someService') }));
    }

    const onRemove = (service) => run(() => services.remove(service.key), t('settings.services.removed', { label: service.label }));
    const onDisconnect = (service) => run(() => services.disconnect(service.key), t('settings.services.disconnected', { label: service.label }));

    onMounted(async () => {
        await Promise.all([loadServices(), loadProducts()]);
        announceConnectionOutcome();
    });

    return {
        allAdded,
        available,
        editing,
        importSales,
        importerOf,
        importingCatalogue,
        importingSales,
        importers,
        linkerOpen,
        linking,
        modalOpen,
        onDisconnect,
        onImportCatalogue,
        onItemLinked,
        onPublishCatalogue,
        onPublishReferences,
        onRemove,
        onSaved,
        openAdd,
        openEdit,
        products,
        publishingCatalogue,
        reimport,
        services,
    };
}
