<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import BaseSwitch from '../components/ui/BaseSwitch.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import StatusBadge from '../components/ui/StatusBadge.vue';
import BackLink from '../components/ui/BackLink.vue';
import RenditionCard from '../components/designs/RenditionCard.vue';
import DesignForm from '../components/designs/DesignForm.vue';
import CategoryVariantsEditor from '../components/products/CategoryVariantsEditor.vue';
import ReleaseEditor from '../components/planning/ReleaseEditor.vue';
import ReleaseTimeline from '../components/planning/ReleaseTimeline.vue';
import { categoriesToDecline, hasProducts, isValidated, offeredVariants, pendingRenditions, type DesignPayload, type Rendition, type RenditionPayload } from '../../domain/design.ts';
import type { Category } from '../../domain/product.ts';
import { useDesign } from '../../application/useDesign.ts';
import { useDesignBoard } from '../../application/useDesignBoard.ts';
import { useDesignVariantWrites, useRenditionWrites } from '../../application/useDesignWrites.ts';
import { formatDateTime } from '../../i18n/useDate.ts';
import { useDesignRelease } from '../../application/useDesignRelease.ts';
import { useReleaseActions } from '../../application/useReleaseActions.ts';
import { ownerUrl } from '../composables/planningLinks.ts';
import { useCategories } from '../../application/useCategories.ts';
import { leaveAfterSave } from '../../application/useNavigation.ts';
import { firstError } from '../../application/loadErrors.ts';
import { listUrl } from '../../application/useQueryState.ts';
import { useMutation } from '../../application/useMutation.ts';
import { useSaved } from '../../application/useSaved.ts';

const props = defineProps<{ designId: string }>();

const { design, loadError: designError, load, update, remove, workOn, validate } = useDesign(props.designId);
const { decline, adjust, withdraw } = useRenditionWrites();
const { addVariant, renameVariant, archiveVariant, removeVariant } = useDesignVariantWrites();
const { board, loadError: boardError, load: loadBoard, startCollection } = useDesignBoard();
const { categories, activeCategories, load: loadCategories } = useCategories();
const { designRelease, loadError: releaseError, load: loadRelease } = useDesignRelease(props.designId);
const failure = firstError(designError, boardError, releaseError);
const { run, busy } = useMutation({ reload: () => load() });
const releases = useReleaseActions({ reload: loadRelease, busy });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const editOpen = ref(false);
const releaseOpen = ref(false);
const ownRelease = computed(() => (designRelease.value?.inherited ? undefined : designRelease.value?.release ?? undefined));

const validated = computed(() => isValidated(design.value));
const available = computed(() => categoriesToDecline(design.value, activeCategories.value));
const pending = computed(() => pendingRenditions(design.value));
const produced = computed(() => hasProducts(design.value));
const offered = computed(() => offeredVariants(design.value));
const productNames = computed(() => pending.value.map((d) => d.displayName).join(', '));

const onDecline = (category: Category) => run(() => decline(props.designId, category.id), t('designs.detail.declined', { name: category.name }));
const onWithdraw = (rendition: Rendition) => run(() => withdraw(props.designId, rendition.id), t('designs.detail.withdrawn', { name: rendition.category.name }));
const onBench = (current: boolean) => run(() => workOn(props.designId, current), t(current ? 'designs.detail.backOnBench' : 'designs.detail.setAside'));

const submitAdjust = (rendition: Rendition) => (payload: RenditionPayload) => adjust(props.designId, rendition.id, payload);
const onUpdate = async (payload: DesignPayload) => { await update(props.designId, payload); };

const onAdjusted = (rendition: Rendition) => done(t('designs.detail.adjusted', { name: rendition.category.name }));

async function saveVariant(write: () => Promise<unknown>, message: string) {
    await write();
    await done(message);
}
const onAddVariant = (variant: string) => saveVariant(() => addVariant(props.designId, variant), t('designs.variants.added', { variant }));
const onRenameVariant = (from: string, to: string) => saveVariant(() => renameVariant(props.designId, from, to), t('designs.variants.renamed', { variant: to }));
const onArchiveVariant = (variant: string, archived: boolean) => saveVariant(() => archiveVariant(props.designId, variant, archived), t(archived ? 'designs.variants.archived' : 'designs.variants.restored', { variant }));
const onRemoveVariant = (variant: string) => saveVariant(() => removeVariant(props.designId, variant), t('designs.variants.removed', { variant }));

const onValidate = () => run(() => validate(props.designId), ({ productsCreated }) => t('designs.detail.validated', productsCreated));

async function onRemove() {
    if (!design.value) return;
    const { name } = design.value;
    if (await useMutation().run(() => remove(props.designId), t('designs.detail.removed', { name }))) leaveAfterSave(listUrl('/designs'));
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

const reload = () => Promise.all([load(), loadBoard(), loadCategories(), loadRelease()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="design?.name ?? t('designs.detail.titleFallback')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/designs')">{{ t('designs.detail.back') }}</BackLink></template>
        <template #actions>
            <template v-if="design">
                <ConfirmButton
                    v-if="!produced"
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
                    v-if="design.readyToValidate"
                    variant="primary"
                    :label="produced ? t('designs.detail.createNewProducts') : t('designs.detail.validate')"
                    :title="t(produced ? 'designs.detail.createTitle' : 'designs.detail.validateTitle', { name: design.name })"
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
                    <div class="design-page__decline">
                        <span class="design-page__decline-label">{{ t('designs.detail.declineOn') }}</span>
                        <BaseButton v-for="category in available" :key="category.id" variant="secondary" @click="onDecline(category)">
                            <Plus size="0.875rem" aria-hidden="true" /> {{ category.name }}
                        </BaseButton>
                        <span v-if="activeCategories.length === 0" class="design-page__hint">{{ t('designs.detail.noCategories') }}</span>
                        <span v-else-if="available.length === 0" class="design-page__hint">{{ t('designs.detail.allDeclined') }}</span>
                    </div>
                </header>

                <EmptyState v-if="design.renditions.length === 0">{{ t('designs.detail.noRenditions') }}</EmptyState>
                <div v-else class="design-page__renditions">
                    <RenditionCard
                        v-for="rendition in design.renditions"
                        :key="rendition.id"
                        :rendition="rendition"
                        :categories="categories"
                        :locked="Boolean(rendition.productId)"
                        :variants="offered"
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

        <BaseModal v-model:open="releaseOpen" :context="design?.name" :title="ownRelease ? t('planning.form.editTitle') : t('planning.form.planTitle')">
            <ReleaseEditor :owner="{ kind: 'design', id: designId }" v-bind="ownRelease ? { release: ownRelease } : {}" @saved="onReleaseSaved" @cancel="releaseOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="editOpen" :context="design?.name" :title="t('designs.detail.editTitle')">
            <DesignForm v-if="design" :design="design" :collections="board?.collections ?? []" :submit="onUpdate" :create-collection="startCollection" @saved="onSaved" @cancel="editOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.design-page { display: grid; grid-template-columns: minmax(0, 1fr) 22rem; gap: var(--space-5); align-items: start; }
.design-page__main { display: flex; flex-direction: column; gap: var(--space-4); min-width: 0; }
.design-page__heading { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.design-page__title { margin: 0; font-size: var(--font-size-xl); }
.design-page__decline { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-left: auto; }
.design-page__decline-label { color: var(--color-muted); font-size: var(--font-size-md); }
.design-page__hint { color: var(--color-muted); font-size: var(--font-size-md); }
.design-page__renditions { display: grid; grid-template-columns: repeat(auto-fill, minmax(20rem, 1fr)); gap: var(--space-4); align-items: start; }
.design-page__notes { white-space: pre-line; }
.design-page__side { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.design-page__variants { display: flex; flex-direction: column; gap: var(--space-2); }
.design-page__variants p { margin: 0; }
.design-page__bench { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); padding: var(--space-3) var(--space-4); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); font-weight: 600; }
.design-page__inherited { margin: 0; color: var(--color-muted); overflow-wrap: anywhere; }

@media (max-width: 68.75rem) {
    .design-page { grid-template-columns: minmax(0, 1fr); }
}
</style>
