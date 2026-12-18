<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import FormModal from '../components/ui/FormModal.vue';
import BaseSwitch from '../components/ui/BaseSwitch.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import StatusBadge from '../components/ui/StatusBadge.vue';
import BackLink from '../components/ui/BackLink.vue';
import DeclinationCard from '../components/designs/DeclinationCard.vue';
import DesignForm from '../components/designs/DesignForm.vue';
import ReleaseForm from '../components/planning/ReleaseForm.vue';
import ReleaseTimeline from '../components/planning/ReleaseTimeline.vue';
import type { Declination, Gabarit } from '../types/design.ts';
import { useDesign, useDesignBoard, useDesignProgress, useGabarits } from '../composables/useDesigns.ts';
import { formatDateTime } from '../composables/useDate.ts';
import { ownerUrl, useDesignRelease, useReleaseActions } from '../composables/usePlanning.ts';
import { useProductTypes } from '../composables/useProductTypes.ts';
import { leaveAfterSave } from '../composables/useNavigation.ts';
import { firstError } from '../composables/loadErrors.ts';
import { listUrl } from '../composables/useQueryState.ts';
import { useMutation } from '../composables/useMutation.ts';
import { useSaved } from '../composables/useSaved.ts';

const props = defineProps<{ designId: string }>();

const { design, loadError: designError, load, update, remove, workOn, decline, adjust, withdraw, tick, validate } = useDesign(props.designId);
const { board, loadError: boardError, load: loadBoard, saveCollection } = useDesignBoard();
const { gabarits, loadError: gabaritsError, load: loadGabarits } = useGabarits();
const { load: loadTypes } = useProductTypes();
const { designRelease, loadError: releaseError, load: loadRelease } = useDesignRelease(props.designId);
async function createCollection(name: string) {
    const created = await saveCollection(null, { name });
    await loadBoard();
    return created;
}
const failure = firstError(designError, boardError, gabaritsError, releaseError);
const releases = useReleaseActions({ reload: loadRelease });
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const editOpen = ref(false);
const releaseOpen = ref(false);
const ownRelease = computed(() => (designRelease.value?.inherited ? undefined : designRelease.value?.release ?? undefined));

const validated = computed(() => design.value?.status === 'validated');
const available = computed(() => gabarits.value.filter((gabarit) => !design.value?.declinations.some((d) => d.gabarit.id === gabarit.id)));
const { pending, hasProducts, ready } = useDesignProgress(design);
const adaptationsLeft = computed(() => design.value?.declinations.reduce((left, d) => left + d.adaptations.length - d.doneAdaptations.length, 0) ?? 0);
const productNames = computed(() => pending.value.map((d) => d.displayName).join(', '));

const onDecline = (gabarit: Gabarit) => run(() => decline(gabarit.id), t('designs.detail.declined', { name: gabarit.name }));
const onTick = (declination: Declination, adaptation: string, done: boolean) => run(() => tick(declination.id, adaptation, done));
const onWithdraw = (declination: Declination) => run(() => withdraw(declination.id), t('designs.detail.withdrawn', { name: declination.gabarit.name }));
const onBench = (current: boolean) => run(() => workOn(current), t(current ? 'designs.detail.backOnBench' : 'designs.detail.setAside'));

const submitAdjust = (declination: Declination) => (payload: Record<string, unknown>) => adjust(declination.id, payload);

async function onAdjusted(declination: Declination) {
    await done(t('designs.detail.adjusted', { name: declination.gabarit.name }), () => Promise.all([load(), loadTypes()]));
}

const onValidate = () => run(validate, ({ productsCreated }) => t('designs.detail.validated', productsCreated));

async function onRemove() {
    if (!design.value) return;
    const { name } = design.value;
    if (await useMutation().run(remove, t('designs.detail.removed', { name }))) leaveAfterSave(listUrl('/designs'));
}

async function onSaved({ name }: { name: string }) {
    editOpen.value = false;
    await done(t('designs.detail.updated', { name }), () => Promise.all([load(), loadRelease()]));
}

async function onReleaseSaved() {
    const planned = !ownRelease.value;
    releaseOpen.value = false;
    if (design.value) await releases.saved(design.value.name, planned);
}

const onTickRelease = (step: string, done: boolean) => (ownRelease.value ? releases.ticked(ownRelease.value, step, done) : undefined);
const onCancelRelease = () => (design.value && ownRelease.value ? releases.cancelled(design.value.name, ownRelease.value) : undefined);

const reload = () => Promise.all([load(), loadGabarits(), loadBoard(), loadTypes(), loadRelease()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="design?.name ?? t('designs.detail.titleFallback')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/designs')">{{ t('designs.detail.back') }}</BackLink></template>
        <template #actions>
            <template v-if="design">
                <ConfirmButton
                    v-if="!hasProducts"
                    destructive
                    variant="delete"
                    :label="t('common.delete')"
                    :title="t('designs.detail.deleteTitle', { name: design.name })"
                    :confirm-label="t('designs.detail.deleteConfirm')"
                    :message="t('designs.detail.deleteMessage')"
                    @confirm="onRemove"
                />
                <BaseButton variant="secondary" @click="editOpen = true">{{ t('common.edit') }}</BaseButton>
                <ConfirmButton
                    v-if="ready"
                    variant="primary"
                    :label="hasProducts ? t('designs.detail.createNewProducts') : t('designs.detail.validate')"
                    :title="t(hasProducts ? 'designs.detail.createTitle' : 'designs.detail.validateTitle', { name: design.name })"
                    :consequence="t('designs.detail.validateConsequence', { count: pending.length }, pending.length)"
                    :confirm-label="t('designs.detail.createConfirm', { count: pending.length }, pending.length)"
                    :message="t('designs.detail.validateMessage', { products: productNames })"
                    @confirm="onValidate"
                />
            </template>
        </template>

        <template v-if="design" #badge>
            <StatusBadge v-if="validated" tone="success">{{ t('designs.validatedOn', { date: formatDateTime(design.validatedAt) }) }}</StatusBadge>
        </template>
        <template v-if="design" #meta>
            <i18n-t v-if="design.collection" keypath="designs.detail.collection" scope="global">
                <template #name><a :href="`/designs?collection=${design.collection.id}`">{{ design.collection.name }}</a></template>
            </i18n-t>
            <template v-else>{{ t('designs.noCollection') }}</template>
            <template v-if="design.notes"> · <span class="design-page__notes">{{ design.notes }}</span></template>
        </template>

        <div v-if="design" class="design-page">
            <section class="design-page__main" aria-labelledby="declinations-title">
                <header class="design-page__heading">
                    <h2 id="declinations-title" class="design-page__title">{{ t('designs.detail.declinations') }}</h2>
                    <span v-if="adaptationsLeft > 0" class="design-page__left">{{ t('designs.workbench.remaining', adaptationsLeft) }}</span>
                    <div class="design-page__decline">
                        <span class="design-page__decline-label">{{ t('designs.detail.declineOn') }}</span>
                        <BaseButton v-for="gabarit in available" :key="gabarit.id" variant="secondary" @click="onDecline(gabarit)">
                            <Plus size="0.875rem" aria-hidden="true" /> {{ gabarit.name }}
                        </BaseButton>
                        <span v-if="gabarits.length === 0" class="design-page__hint">{{ t('designs.detail.noGabarits') }}</span>
                        <span v-else-if="available.length === 0" class="design-page__hint">{{ t('designs.detail.allDeclined') }}</span>
                    </div>
                </header>

                <EmptyState v-if="design.declinations.length === 0">{{ t('designs.detail.noDeclinations') }}</EmptyState>
                <div v-else class="design-page__declinations">
                    <DeclinationCard
                        v-for="declination in design.declinations"
                        :key="declination.id"
                        :declination="declination"
                        :locked="Boolean(declination.productId)"
                        @tick="(adaptation, done) => onTick(declination, adaptation, done)"
                        :submit="submitAdjust(declination)"
                        @saved="onAdjusted(declination)"
                        @withdraw="onWithdraw(declination)"
                    />
                </div>
            </section>

            <aside class="design-page__side">
                <label v-if="!validated" class="design-page__bench"><span>{{ t('designs.onBench') }}</span><BaseSwitch :model-value="design.current" @update:model-value="onBench" /></label>
                <template v-if="designRelease">
                    <template v-if="designRelease.inherited">
                        <p class="design-page__inherited">
                            <i18n-t keypath="planning.design.inherited" scope="global"><template #name><a :href="ownerUrl(designRelease.release.owner)">{{ designRelease.release.owner.name }}</a></template></i18n-t>
                        </p>
                        <ReleaseTimeline :release="designRelease.release" readonly />
                    </template>
                    <ReleaseTimeline v-else-if="ownRelease" :release="ownRelease" editable @tick="onTickRelease" @edit="releaseOpen = true" @cancel="onCancelRelease" />
                    <div v-if="!ownRelease" class="design-page__release-actions">
                        <BaseButton variant="secondary" @click="releaseOpen = true">{{ designRelease.inherited ? t('planning.design.planApart') : t('planning.form.planTitle') }}</BaseButton>
                    </div>
                </template>
            </aside>
        </div>

        <FormModal v-model:open="releaseOpen" :context="design?.name" :title="ownRelease ? t('planning.form.editTitle') : t('planning.form.planTitle')">
            <ReleaseForm :owner="{ kind: 'design', id: designId }" :release="ownRelease" @saved="onReleaseSaved" @cancel="releaseOpen = false" />
        </FormModal>
        <FormModal v-model:open="editOpen" :context="design?.name" :title="t('designs.detail.editTitle')">
            <DesignForm v-if="design" :design="design" :collections="board?.collections ?? []" :submit="update" :create-collection="createCollection" @saved="onSaved" @cancel="editOpen = false" />
        </FormModal>
    </AppLayout>
</template>

<style scoped>
.design-page { display: grid; grid-template-columns: minmax(0, 1fr) 22rem; gap: var(--space-5); align-items: start; }
.design-page__main { display: flex; flex-direction: column; gap: var(--space-4); min-width: 0; }
.design-page__heading { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.design-page__title { margin: 0; font-size: var(--font-size-xl); }
.design-page__left { color: var(--color-muted); font-size: var(--font-size-md); }
.design-page__decline { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-left: auto; }
.design-page__decline-label { color: var(--color-muted); font-size: var(--font-size-md); }
.design-page__hint { color: var(--color-muted); font-size: var(--font-size-md); }
.design-page__declinations { display: grid; grid-template-columns: repeat(auto-fill, minmax(20rem, 1fr)); gap: var(--space-4); align-items: start; }
.design-page__notes { white-space: pre-line; }
.design-page__side { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.design-page__bench { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); padding: var(--space-3) var(--space-4); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); font-weight: 600; }
.design-page__inherited { margin: 0; color: var(--color-muted); }
.design-page__release-actions { display: flex; justify-content: flex-start; }

@media (max-width: 68.75rem) {
    .design-page { grid-template-columns: minmax(0, 1fr); }
}
</style>
