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
import RenditionCard from '../components/designs/RenditionCard.vue';
import CategoryVariantsEditor from '../components/products/CategoryVariantsEditor.vue';
import DesignForm from '../components/designs/DesignForm.vue';
import ReleaseForm from '../components/planning/ReleaseForm.vue';
import ReleaseTimeline from '../components/planning/ReleaseTimeline.vue';
import type { Rendition, Format } from '../types/design.ts';
import { useDesign, useDesignBoard, useDesignProgress, useFormats } from '../composables/useDesigns.ts';
import { formatDateTime } from '../composables/useDate.ts';
import { ownerUrl, useDesignRelease, useReleaseActions } from '../composables/usePlanning.ts';
import { leaveAfterSave } from '../composables/useNavigation.ts';
import { firstError } from '../composables/loadErrors.ts';
import { listUrl } from '../composables/useQueryState.ts';
import { useMutation } from '../composables/useMutation.ts';
import { useSaved } from '../composables/useSaved.ts';

const props = defineProps<{ designId: string }>();

const { design, loadError: designError, load, update, remove, workOn, decline, adjust, withdraw, tick, validate, addVariant, renameVariant, archiveVariant, removeVariant } = useDesign(props.designId);
const { board, loadError: boardError, load: loadBoard, saveCollection } = useDesignBoard();
const { formats, loadError: formatsError, load: loadFormats } = useFormats();
const { designRelease, loadError: releaseError, load: loadRelease } = useDesignRelease(props.designId);
async function createCollection(name: string) {
    const created = await saveCollection(null, { name });
    await loadBoard();
    return created;
}
const failure = firstError(designError, boardError, formatsError, releaseError);
const releases = useReleaseActions({ reload: loadRelease });
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const editOpen = ref(false);
const releaseOpen = ref(false);
const ownRelease = computed(() => (designRelease.value?.inherited ? undefined : designRelease.value?.release ?? undefined));

const validated = computed(() => design.value?.status === 'validated');
const available = computed(() => formats.value.filter((format) => !design.value?.renditions.some((d) => d.format.id === format.id)));
const { pending, hasProducts, ready } = useDesignProgress(design);
const adaptationsLeft = computed(() => design.value?.renditions.reduce((left, d) => left + d.adaptations.length - d.doneAdaptations.length, 0) ?? 0);
const productNames = computed(() => pending.value.map((d) => d.displayName).join(', '));

const onDecline = (format: Format) => run(() => decline(format.id), t('designs.detail.declined', { name: format.name }));
const onTick = (rendition: Rendition, adaptation: string, done: boolean) => run(() => tick(rendition.id, adaptation, done));
const onWithdraw = (rendition: Rendition) => run(() => withdraw(rendition.id), t('designs.detail.withdrawn', { name: rendition.format.name }));
const onBench = (current: boolean) => run(() => workOn(current), t(current ? 'designs.detail.backOnBench' : 'designs.detail.setAside'));

const submitAdjust = (rendition: Rendition) => (payload: Record<string, unknown>) => adjust(rendition.id, payload);

const onAdjusted = (rendition: Rendition) => done(t('designs.detail.adjusted', { name: rendition.format.name }));

const offeredVariants = computed(() => design.value?.variants.filter((variant) => !design.value?.archivedVariants.includes(variant)) ?? []);

async function saveVariant(write: () => Promise<unknown>, message: string) {
    await write();
    await done(message);
}
const onAddVariant = (variant: string) => saveVariant(() => addVariant(variant), t('designs.variants.added', { variant }));
const onRenameVariant = (from: string, to: string) => saveVariant(() => renameVariant(from, to), t('designs.variants.renamed', { variant: to }));
const onArchiveVariant = (variant: string, archived: boolean) => saveVariant(() => archiveVariant(variant, archived), t(archived ? 'designs.variants.archived' : 'designs.variants.restored', { variant }));
const onRemoveVariant = (variant: string) => saveVariant(() => removeVariant(variant), t('designs.variants.removed', { variant }));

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

const reload = () => Promise.all([load(), loadFormats(), loadBoard(), loadRelease()]);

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
                <BaseButton v-if="designRelease && !ownRelease" variant="secondary" @click="releaseOpen = true">{{ designRelease.inherited ? t('planning.design.planApart') : t('planning.form.planTitle') }}</BaseButton>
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
            <section class="design-page__main" aria-labelledby="renditions-title">
                <header class="design-page__heading">
                    <h2 id="renditions-title" class="design-page__title">{{ t('designs.detail.renditions') }}</h2>
                    <span v-if="adaptationsLeft > 0" class="design-page__left">{{ t('designs.workbench.remaining', adaptationsLeft) }}</span>
                    <div class="design-page__decline">
                        <span class="design-page__decline-label">{{ t('designs.detail.declineOn') }}</span>
                        <BaseButton v-for="format in available" :key="format.id" variant="secondary" @click="onDecline(format)">
                            <Plus size="0.875rem" aria-hidden="true" /> {{ format.name }}
                        </BaseButton>
                        <span v-if="formats.length === 0" class="design-page__hint">{{ t('designs.detail.noFormats') }}</span>
                        <span v-else-if="available.length === 0" class="design-page__hint">{{ t('designs.detail.allDeclined') }}</span>
                    </div>
                </header>

                <EmptyState v-if="design.renditions.length === 0">{{ t('designs.detail.noRenditions') }}</EmptyState>
                <div v-else class="design-page__renditions">
                    <RenditionCard
                        v-for="rendition in design.renditions"
                        :key="rendition.id"
                        :rendition="rendition"
                        :locked="Boolean(rendition.productId)"
                        :variants="offeredVariants"
                        @tick="(adaptation, done) => onTick(rendition, adaptation, done)"
                        :submit="submitAdjust(rendition)"
                        @saved="onAdjusted(rendition)"
                        @withdraw="onWithdraw(rendition)"
                    />
                </div>
            </section>

            <aside class="design-page__side">
                <label v-if="!validated" class="design-page__bench"><span>{{ t('designs.onBench') }}</span><BaseSwitch :model-value="design.current" @update:model-value="onBench" /></label>
                <section class="design-page__variants" aria-labelledby="variants-title">
                    <h2 id="variants-title" class="design-page__title">{{ t('designs.variants.title') }}</h2>
                    <p class="design-page__hint">{{ t('designs.variants.hint') }}</p>
                    <CategoryVariantsEditor
                        :model-value="design.variants"
                        :archived="design.archivedVariants"
                        :sortable="false"
                        :rename="onRenameVariant"
                        :persist-add="onAddVariant"
                        :persist-archive="onArchiveVariant"
                        :persist-remove="onRemoveVariant"
                    />
                </section>
                <template v-if="designRelease">
                    <template v-if="designRelease.inherited">
                        <p class="design-page__inherited">
                            <i18n-t keypath="planning.design.inherited" scope="global"><template #name><a :href="ownerUrl(designRelease.release.owner)">{{ designRelease.release.owner.name }}</a></template></i18n-t>
                        </p>
                        <ReleaseTimeline :release="designRelease.release" readonly />
                    </template>
                    <ReleaseTimeline v-else-if="ownRelease" :release="ownRelease" editable @tick="onTickRelease" @edit="releaseOpen = true" @cancel="onCancelRelease" />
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
.design-page__renditions { display: grid; grid-template-columns: repeat(auto-fill, minmax(20rem, 1fr)); gap: var(--space-4); align-items: start; }
.design-page__notes { white-space: pre-line; }
.design-page__side { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.design-page__variants { display: flex; flex-direction: column; gap: var(--space-2); }
.design-page__variants p { margin: 0; }
.design-page__bench { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); padding: var(--space-3) var(--space-4); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); font-weight: 600; }
.design-page__inherited { margin: 0; color: var(--color-muted); }

@media (max-width: 68.75rem) {
    .design-page { grid-template-columns: minmax(0, 1fr); }
}
</style>
