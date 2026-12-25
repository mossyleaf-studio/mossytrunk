<script setup lang="ts">
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import EmptyState from '../ui/EmptyState.vue';
import BaseModal from '../ui/BaseModal.vue';
import ExternalItemLinker from '../import/ExternalItemLinker.vue';
import ImportProblem from '../import/ImportProblem.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import ConnectedServices from './ConnectedServices.vue';
import ServiceModal from './ServiceModal.vue';
import { useCatalogueSync } from '../../../application/useCatalogueSync.ts';
import { useConnectedServices } from '../../../application/useConnectedServices.ts';
import { useServiceActions } from '../../../application/useServiceActions.ts';
import { useServiceImport } from '../../../application/useServiceImport.ts';
import { useServiceModal } from '../../../application/useServiceModal.ts';
import { isReady } from '../../../domain/service.ts';

const { t } = useI18n();
const connected = useConnectedServices();
const { allAdded, available, importerOf, importers, importingSales, loadProducts, products, productsError, services } = connected;
const { editing, linkerOpen, linking, modalOpen, openAdd, openEdit } = useServiceModal();
const { onDisconnect, onRemove, onSaved } = useServiceActions(connected);
const { importSales, onItemLinked, reimport } = useServiceImport(connected, { linking });
const { importingCatalogue, onImportCatalogue, onPublishCatalogue, onPublishReferences, publishingCatalogue } = useCatalogueSync(connected);
</script>

<template>
    <BaseCard :title="t('settings.services.title')">
        <template v-if="!allAdded && services.added.value.length" #actions>
            <BaseButton variant="secondary" @click="openAdd"><Plus size="1rem" aria-hidden="true" /> {{ t('settings.services.add') }}</BaseButton>
        </template>
        <p class="connected-settings__intro">{{ t('settings.services.intro') }}</p>
        <template v-for="importer in importers" :key="importer.service.key">
            <Transition name="drop">
                <ImportProblem v-if="importer.problem.value" class="connected-settings__problem" :problem="importer.problem.value" @dismiss="importer.dismiss" />
            </Transition>
        </template>
        <LoadFailure v-if="productsError" class="connected-settings__problem" :error="productsError" @retry="loadProducts" />
        <ConnectedServices
            v-if="services.added.value.length"
            :services="services.added.value"
            @edit="openEdit"
            @remove="onRemove"
            @disconnect="onDisconnect"
            :importing="importingCatalogue"
            :importing-sales="importingSales"
            :publishing="publishingCatalogue"
            @import-sales="importSales"
            @open-items="(service) => (linking = importerOf(service) ?? null)"
            @import-catalogue="(service, file) => onImportCatalogue(service, () => services.importCatalogue(service.key, file))"
            @read-catalogue="(service) => onImportCatalogue(service, () => services.readCatalogue(service.key))"
            @publish-references="onPublishReferences"
            @publish-catalogue="onPublishCatalogue"
        />
        <EmptyState v-else :action="allAdded ? null : t('settings.services.add')" @action="openAdd">{{ t('settings.services.empty', { available }) }}</EmptyState>
    </BaseCard>
    <ServiceModal
        v-model:open="modalOpen"
        :services="services.services.value"
        :editing="editing"
        :add="services.add"
        :update="services.update"
        @saved="onSaved"
    />
    <BaseModal v-model:open="linkerOpen" size="lg" :context="linking?.service.label" :title="t('settings.connected.items')">
        <ExternalItemLinker
            v-if="linking"
            :label="linking.service.label"
            :items="linking.items.value"
            :products="products"
            :submit="linking.link"
            :importing="linking.importing.value"
            :can-import="isReady(linking.service)"
            @linked="onItemLinked(linking, $event)"
            @reimport="reimport(linking)"
        />
    </BaseModal>
</template>

<style scoped>
.connected-settings__intro { margin: 0 0 var(--space-4); color: var(--color-muted); font-size: var(--font-size-md); }
.connected-settings__problem { margin-bottom: var(--space-4); }
</style>
