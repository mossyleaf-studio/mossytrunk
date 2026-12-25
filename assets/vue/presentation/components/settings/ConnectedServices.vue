<script setup lang="ts">
import { Download, Link2, Pencil, RefreshCw, Trash2, Unplug, Upload } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import RowActions from '../ui/RowActions.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { isReady } from '../../../domain/service.ts';
import { SALES_CONTEXTS, UNKNOWN_ITEMS } from '../../composables/serviceOptions.ts';
import type { Service } from '../../../domain/service.ts';

const { t } = useI18n();

const props = withDefaults(defineProps<{
    services: Service[];
    importing?: string | null | undefined;
    importingSales?: string | null | undefined;
    publishing?: string | null | undefined;
}>(), { importing: null, importingSales: null, publishing: null });
const emit = defineEmits<{ edit: [service: Service]; remove: [service: Service]; disconnect: [service: Service]; 'import-sales': [service: Service]; 'open-items': [service: Service]; 'import-catalogue': [service: Service, file: File]; 'read-catalogue': [service: Service]; 'publish-references': [service: Service]; 'publish-catalogue': [service: Service] }>();

const pickers: Record<string, HTMLInputElement> = {};

const keepPicker = (key: string, element: unknown) => { if (element instanceof HTMLInputElement) pickers[key] = element; };

const labelOf = (options: { value: string; label: string }[], value: string) => {
    const label = options.find((option) => option.value === value)?.label;
    return (label ? t(label) : value).toLocaleLowerCase();
};

const optionsLine = ({ connection }: Service) => (connection ? t('settings.connected.options', {
    sales: labelOf(SALES_CONTEXTS, connection.salesContext),
    unknown: labelOf(UNKNOWN_ITEMS, connection.unknownItems),
}) : '');

const busyLine = ({ key }: Service) => {
    if (props.importing === key) return t('settings.connected.importingCatalogue');
    return props.publishing === key ? t('settings.connected.publishingCatalogue') : null;
};

function status(service: Service): { tone: 'danger' | 'success' | 'warning'; label: string } {
    const connection = service.connection;
    if (!connection?.configured) return { tone: 'danger', label: t('settings.connected.status.incomplete') };
    if (!service.authorizes) return { tone: 'success', label: t('settings.connected.status.ready') };
    return connection.authorized ? { tone: 'success', label: t('settings.connected.status.connected') } : { tone: 'warning', label: t('settings.connected.status.toConnect') };
}

function menuOf(service: Service) {
    const { label, connection } = service;
    const ask = (action: string) => t('ui.confirm.title', { action });
    return [
        { label: t('settings.connected.items'), icon: Link2, run: () => emit('open-items', service) },
        service.importsCatalogue && { label: t('settings.connected.importCatalogue'), icon: Upload, disabled: props.importing === service.key, run: () => pickers[service.key]?.click() },
        service.readsCatalogue && connection?.authorized && { label: t('settings.connected.importCatalogue'), icon: Download, disabled: props.importing === service.key, run: () => emit('read-catalogue', service) },
        service.publishesReferences && connection?.authorized && {
            label: t('settings.connected.publishReferences', { label }),
            icon: Upload,
            title: ask(t('settings.connected.publishReferences', { label })),
            message: t('settings.connected.publishReferencesMessage', { label }),
            confirmLabel: t('settings.connected.publishReferencesConfirm'),
            run: () => emit('publish-references', service),
        },
        service.publishesCatalogue && isReady(service) && {
            label: t('settings.connected.publishCatalogue'),
            icon: Upload,
            title: t('settings.connected.publishCatalogueTitle', { label }),
            message: t('settings.connected.publishCatalogueMessage', { label }),
            confirmLabel: t('settings.connected.publishCatalogue'),
            disabled: [props.importingSales, props.publishing].includes(service.key),
            run: () => emit('publish-catalogue', service),
        },
        { label: t('settings.connected.edit'), icon: Pencil, run: () => emit('edit', service) },
        connection?.authorized && {
            label: t('settings.connected.disconnect'),
            icon: Unplug,
            title: t('settings.connected.disconnectTitle', { label }),
            message: t('settings.connected.disconnectMessage'),
            confirmLabel: t('settings.connected.disconnectConfirm', { label }),
            run: () => emit('disconnect', service),
        },
        {
            label: t('settings.connected.delete'),
            icon: Trash2,
            destructive: true,
            title: ask(t('settings.connected.remove', { label })),
            message: t('settings.connected.removeMessage'),
            confirmLabel: t('settings.connected.removeConfirm'),
            run: () => emit('remove', service),
        },
    ].filter((item) => !!item);
}

function picked(service: Service, event: Event) {
    if (!(event.target instanceof HTMLInputElement)) return;
    const file = event.target.files?.[0];
    if (file) emit('import-catalogue', service, file);
    event.target.value = '';
}
</script>

<template>
    <ul class="connected-services">
        <li v-for="service in services" :key="service.key" class="connected-services__row">
            <span class="connected-services__mark" aria-hidden="true">{{ service.label.slice(0, 2) }}</span>
            <div class="connected-services__body">
                <p class="connected-services__title">
                    <span class="connected-services__name">{{ service.label }}</span>
                    <span v-if="service.connection?.accountName" class="connected-services__account">{{ service.connection.accountName }}</span>
                    <StatusBadge :tone="status(service).tone">{{ status(service).label }}</StatusBadge>
                </p>
                <p class="connected-services__options">
                    {{ optionsLine(service) }}
                    <template v-if="service.connection?.itemsToLink">
                        · <button type="button" class="connected-services__waiting" @click="emit('open-items', service)">{{ t('settings.connected.itemsToLink', service.connection.itemsToLink) }}</button>
                    </template>
                </p>
                <p v-if="busyLine(service)" class="connected-services__busy" role="status">{{ busyLine(service) }}</p>
            </div>
            <div class="actions-row connected-services__actions">
                <BaseButton v-if="!service.connection?.configured" variant="secondary" @click="emit('edit', service)">{{ t('settings.connected.completeAccess') }}</BaseButton>
                <BaseButton v-else-if="!isReady(service)" :href="`/settings/${service.key}/connect`" data-turbo="false">{{ t('settings.connected.connect') }}</BaseButton>
                <BaseButton v-else variant="secondary" :loading="importingSales === service.key" :disabled="publishing === service.key" @click="emit('import-sales', service)">
                    <RefreshCw size="1rem" aria-hidden="true" /> {{ t('settings.connected.importSales') }}
                </BaseButton>
                <RowActions :name="service.label" :label="t('common.more')" :items="menuOf(service)" />
                <input
                    v-if="service.importsCatalogue"
                    :ref="(element) => keepPicker(service.key, element)"
                    class="connected-services__picker"
                    type="file"
                    accept=".csv,text/csv"
                    tabindex="-1"
                    :aria-label="t('settings.connected.importCatalogue')"
                    @change="picked(service, $event)"
                >
            </div>
        </li>
    </ul>
</template>

<style scoped>
.connected-services { margin: 0; padding: 0; list-style: none; }

.connected-services__row {
    display: grid;
    grid-template-columns: 2.25rem minmax(0, 1fr) 19rem;
    align-items: center;
    gap: var(--space-3) var(--space-4);
    padding: var(--space-4) 0;
    border-top: 0.0625rem solid var(--color-border);
}

.connected-services__row:first-child { border-top: none; padding-top: 0; }

.connected-services__mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 50%;
    background: var(--color-accent-soft);
    color: var(--color-accent-strong);
    font-family: var(--font-display);
    font-size: 1rem;
}

.connected-services__body { display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.connected-services__title { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: 0; }
.connected-services__name { font-family: var(--font-display); font-size: var(--font-size-lg); color: var(--color-ink); }
.connected-services__account { color: var(--color-muted); overflow-wrap: anywhere; }

.connected-services__options,
.connected-services__busy { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.connected-services__waiting { padding: 0; border: none; background: none; color: var(--color-warning); font: inherit; text-decoration: underline; cursor: pointer; }

.connected-services__picker {
    position: absolute;
    width: 0.0625rem;
    height: 0.0625rem;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}

@media (max-width: 68.75rem) {
    .connected-services__row { grid-template-columns: 2.25rem minmax(0, 1fr); }
    .connected-services__actions { grid-column: 1 / -1; justify-content: flex-start; }
}
</style>
