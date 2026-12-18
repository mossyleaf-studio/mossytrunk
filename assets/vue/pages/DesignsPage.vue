<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Trash2 } from '@lucide/vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import DesignIndex from '../components/designs/DesignIndex.vue';
import DesignRows from '../components/designs/DesignRows.vue';
import DesignsModals from '../components/designs/DesignsModals.vue';
import BaseSwitch from '../components/ui/BaseSwitch.vue';
import ListToolbar from '../components/ui/ListToolbar.vue';
import ChoiceGroup from '../components/ui/ChoiceGroup.vue';
import WorkbenchCard from '../components/designs/WorkbenchCard.vue';
import ReleaseTimeline from '../components/planning/ReleaseTimeline.vue';
import type { DesignCollection } from '../types/design.ts';
import { DESIGN_STATUSES, useDesignFilters } from '../composables/useDesignFilters.ts';
import { useDesignBoard, useGabarits } from '../composables/useDesigns.ts';
import { firstError } from '../composables/loadErrors.ts';
import { releaseOf, usePlanning, useReleaseActions } from '../composables/usePlanning.ts';
import { useProductTypes } from '../composables/useProductTypes.ts';
import { useMutation } from '../composables/useMutation.ts';

const { board, loadError: boardError, load, createDesign, saveCollection, removeCollection, workOnCollection, validateCollection } = useDesignBoard();
const { gabarits, loadError: gabaritsError, load: loadGabarits, save: saveGabarit, remove: removeGabarit } = useGabarits();
const { load: loadTypes } = useProductTypes();
const { planning, loadError: planningError, load: loadPlanning } = usePlanning();
const failure = firstError(boardError, gabaritsError, planningError);
const releases = useReleaseActions({ reload: loadPlanning });
const { run } = useMutation({ reload: () => load() });
const { t } = useI18n();
const modals = ref<InstanceType<typeof DesignsModals> | null>(null);
const modalActions = { createDesign, saveCollection, saveGabarit, removeGabarit, load, loadGabarits, loadTypes };
const filters = useDesignFilters(board);
const collections = computed(() => board.value?.collections ?? []);
const { selected, allDesigns, onBench } = filters;
const collectionRelease = computed(() => (selected.value?.collection ? releaseOf(planning.value, 'collection', selected.value.collection.id) : null));
const shelfName = (shelf: { collection: DesignCollection | null }) => shelf.collection?.name ?? t('designs.noCollection');
const emptyShelf = computed(() => {
    if (filters.searching.value) return t('designs.shelf.nothingFound');
    if (selected.value && selected.value.designs.length === 0) return t(selected.value.collection ? 'designs.page.collectionEmpty' : 'designs.page.standaloneEmpty');
    return t(`designs.shelf.none.${filters.status.value}`);
});

const onRemoveCollection = ({ id, name }: DesignCollection) => run(() => removeCollection(id), t('designs.page.collectionRemoved', { name }));

async function onBenchToggled(collection: DesignCollection, current: boolean) {
    await run(() => workOnCollection(collection.id, current));
}

async function onValidateCollection(collection: DesignCollection) {
    await run(() => validateCollection(collection.id), ({ productsCreated }) => t('designs.page.collectionValidated', { name: collection.name, count: productsCreated }, productsCreated));
}
const reload = () => Promise.all([load(), loadGabarits(), loadTypes(), loadPlanning()]);
onMounted(reload);
</script>

<template>
    <AppLayout :title="t('designs.page.title')" :failure="failure" @retry="reload">
        <template #actions>
            <BaseButton variant="secondary" @click="modals?.openGabarits()">{{ t('designs.page.gabarits') }}</BaseButton>
            <BaseButton variant="secondary" @click="modals?.openCollection()">{{ t('designs.page.newCollection') }}</BaseButton>
            <BaseButton @click="modals?.newDesign()">{{ t('designs.page.newDesign') }}</BaseButton>
        </template>

        <div v-if="board" class="designs-page">
            <section class="designs-page__bench" aria-labelledby="bench-title">
                <h2 id="bench-title" class="designs-page__bench-title">
                    {{ t('designs.onBench') }}
                    <span v-if="onBench.length" class="designs-page__bench-count">{{ onBench.length }}</span>
                </h2>
                <div v-if="onBench.length" class="designs-page__strip">
                    <WorkbenchCard v-for="design in onBench" :key="design.id" :design="design" class="designs-page__card" />
                </div>
                <EmptyState v-else>{{ t('designs.page.benchEmpty') }}</EmptyState>
            </section>

            <div class="designs-page__atelier">
                <aside class="designs-page__index">
                    <DesignIndex
                        :scope="filters.activeScope.value"
                        @update:scope="filters.scope.value = $event"
                        v-model:search="filters.search.value"
                        :shelves="filters.index.value"
                        :total="allDesigns.length"
                        :searching="filters.searching.value"
                    />
                </aside>

                <section class="designs-page__shelf" aria-labelledby="shelf-title">
                    <header class="designs-page__shelf-header">
                        <div class="designs-page__shelf-heading">
                            <h2 id="shelf-title" class="designs-page__shelf-title">{{ selected ? shelfName(selected) : t('designs.index.all') }}</h2>
                            <p v-if="selected?.collection?.description" class="designs-page__description">{{ selected.collection.description }}</p>
                        </div>
                        <label v-if="selected?.collection" class="designs-page__bench-switch">
                            <BaseSwitch :model-value="selected.collection.current" @update:model-value="onBenchToggled(selected.collection, $event)" />
                            {{ t('designs.onBench') }}
                        </label>
                    </header>

                    <ListToolbar :count="t('designs.filters.count', filters.counts.value[filters.status.value])">
                        <ChoiceGroup v-model="filters.status.value" class="designs-page__statuses" :aria-label="t('designs.filters.status')">
                            <ToggleGroupItem v-for="value in Object.values(DESIGN_STATUSES)" :key="value" :value="value" class="designs-page__status">
                                {{ t(`designs.filters.statuses.${value}`) }} <span class="designs-page__status-count">{{ filters.counts.value[value] }}</span>
                            </ToggleGroupItem>
                        </ChoiceGroup>
                    </ListToolbar>

                    <DesignRows v-if="selected" :designs="selected.shown" :empty="emptyShelf" :resettable="filters.searching.value" @reset="filters.reset()" />
                    <template v-else>
                        <div v-for="group in filters.groups.value" :key="group.key" class="designs-page__group">
                            <h3 class="designs-page__group-title"><button type="button" class="designs-page__group-link" @click="filters.scope.value = group.key">{{ shelfName(group) }}</button></h3>
                            <DesignRows :designs="group.shown" />
                        </div>
                        <DesignRows v-if="filters.groups.value.length === 0" :designs="[]" :empty="emptyShelf" :resettable="filters.searching.value" @reset="filters.reset()" />
                    </template>

                    <ReleaseTimeline
                        v-if="collectionRelease"
                        :release="collectionRelease"
                        editable
                        @tick="(step, done) => collectionRelease && releases.ticked(collectionRelease, step, done)"
                        @edit="modals?.openRelease()"
                        @cancel="selected?.collection && releases.cancelled(selected.collection.name, collectionRelease)"
                    />
                    <footer v-if="selected" class="actions-row">
                        <template v-if="selected.collection">
                            <ConfirmButton
                                destructive :icon="Trash2"
                                :label="t('designs.page.removeCollection', { name: selected.collection.name })"
                                :consequence="t('designs.page.removeCollectionConsequence', { count: selected.designs.length }, selected.designs.length)"
                                :message="t('designs.page.removeCollectionMessage')" :confirm-label="t('designs.page.removeCollectionConfirm')"
                                @confirm="selected.collection && onRemoveCollection(selected.collection)"
                            />
                            <BaseButton variant="ghost" @click="selected.collection && modals?.openCollection(selected.collection)">{{ t('common.edit') }}</BaseButton>
                            <BaseButton v-if="!collectionRelease" variant="secondary" @click="modals?.openRelease()">{{ t('planning.form.planTitle') }}</BaseButton>
                        </template>
                        <BaseButton variant="secondary" @click="modals?.newDesign(selected.collection?.id ?? '')">{{ t('designs.page.addDesign') }}</BaseButton>
                        <ConfirmButton
                            v-if="selected.collection?.readyToValidate"
                            variant="primary" :label="t('designs.page.validateCollection')"
                            :title="t('designs.page.validateTitle', { name: selected.collection.name })"
                            :consequence="t('designs.page.validateConsequence', { count: selected.open }, selected.open)"
                            :message="t('designs.page.validateCollectionMessage')" :confirm-label="t('designs.page.validateConfirm', { count: selected.open }, selected.open)"
                            @confirm="selected.collection && onValidateCollection(selected.collection)"
                        />
                    </footer>
                </section>
            </div>
        </div>

        <DesignsModals
            ref="modals"
            :collections="collections"
            :gabarits="gabarits"
            :collection="selected?.collection ?? undefined"
            :release="collectionRelease ?? undefined"
            :actions="modalActions"
            :releases="releases"
        />
    </AppLayout>
</template>

<style scoped>
.designs-page { display: flex; flex-direction: column; gap: var(--space-6); }

.designs-page__bench-title { display: flex; align-items: baseline; gap: var(--space-2); margin: 0 0 var(--space-3); font-size: 1.35rem; }
.designs-page__bench-count { color: var(--color-muted); font-family: var(--font-body); font-size: var(--font-size); font-weight: 400; }

.designs-page__strip {
    display: grid;
    grid-auto-columns: minmax(15rem, 17rem);
    grid-auto-flow: column;
    gap: var(--space-3);
    overflow-x: auto;
    padding-bottom: var(--space-2);
    scroll-snap-type: x proximity;
    overscroll-behavior-x: contain;
}

.designs-page__card { scroll-snap-align: start; }

.designs-page__atelier { display: grid; grid-template-columns: 15rem minmax(0, 1fr); gap: var(--space-5); align-items: start; }
.designs-page__index { position: sticky; top: var(--space-4); max-height: calc(100vh - var(--space-6)); overflow-y: auto; }

.designs-page__shelf {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    min-width: 0;
    padding: var(--space-5);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius);
    background: var(--color-surface);
}

.designs-page__shelf-header { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-3); }
.designs-page__shelf-heading { min-width: 0; }
.designs-page__shelf-title { margin: 0; font-size: var(--font-size-2xl); line-height: 1.2; }
.designs-page__description { max-width: 40rem; margin: var(--space-1) 0 0; color: var(--color-muted); font-size: var(--font-size-md); }
.designs-page__bench-switch { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--font-size-md); white-space: nowrap; }

.designs-page__statuses { display: flex; gap: var(--space-4); border-bottom: 0.0625rem solid var(--color-border); }

.designs-page__status {
    display: inline-flex;
    align-items: baseline;
    gap: var(--space-1);
    margin-bottom: -0.0625rem;
    padding: var(--space-2) 0;
    border: none;
    border-bottom: 0.125rem solid transparent;
    background: none;
    color: var(--color-muted);
    font: inherit;
    font-size: var(--font-size-md);
    cursor: pointer;
    transition: color var(--transition), border-color var(--transition);
}

.designs-page__status:hover { color: var(--color-ink); }
.designs-page__status[data-state="on"] { border-bottom-color: var(--color-ink); color: var(--color-ink); font-weight: 600; }
.designs-page__status-count { font-size: var(--font-size-sm); font-variant-numeric: tabular-nums; font-weight: 400; }

.designs-page__group + .designs-page__group { margin-top: var(--space-3); }
.designs-page__group-title { margin: 0 0 var(--space-1); font-size: 1rem; }

.designs-page__group-link {
    padding: 0;
    border: none;
    background: none;
    color: var(--color-ink);
    font: inherit;
    cursor: pointer;
}

.designs-page__group-link:hover { text-decoration: underline; text-underline-offset: 0.1875rem; }
.designs-page__group-link:focus-visible { border-radius: var(--radius); }

@media (max-width: 56rem) {
    .designs-page__atelier { grid-template-columns: minmax(0, 1fr); }
    .designs-page__index { position: static; max-height: none; overflow: visible; }
    .designs-page__shelf { padding: var(--space-4); }
    .designs-page__shelf-header { flex-wrap: wrap; }
}
</style>
