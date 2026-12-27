<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { Archive, ArchiveRestore, Check, ChevronDown, ChevronUp, Pencil, Plus, Trash2, X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import ConfirmButton from '../ui/ConfirmButton.vue';
import FieldError from '../ui/FieldError.vue';
import IconButton from '../ui/IconButton.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { useDirtyReport } from '../../../application/dirtyForms.ts';
import { holdActive } from '../../composables/holdFocus.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { sameVariant } from '../../../domain/variantLabel.ts';
import { present } from '../../../domain/present.ts';

const props = withDefaults(defineProps<{
    rename: (from: string, to: string) => Promise<unknown>;
    persistAdd?: ((label: string) => Promise<unknown>) | null | undefined;
    persistRemove?: ((variant: string) => Promise<unknown>) | null | undefined;
    persistArchive?: ((variant: string, archived: boolean) => Promise<unknown>) | null | undefined;
    sortable?: boolean;
}>(), { persistAdd: null, persistRemove: null, persistArchive: null, sortable: true });
const variants = defineModel<string[]>({ required: true });
const archived = defineModel<string[]>('archived', { default: () => [] });
const { t } = useI18n();

const draft = ref('');
const editing = ref<string | null>(null);
const newLabel = ref('');
const { saving, errors: saveErrors, run } = useFormSubmit('save', { byField: false });
const error = ref<string | null | undefined>(null);
const renameError = ref<string | null | undefined>(null);
const renameInput = ref<HTMLInputElement[] | null>(null);
const draftInput = ref<HTMLInputElement | null>(null);
const list = ref<HTMLOListElement | null>(null);

const markPending = useDirtyReport();
watch(() => draft.value.trim() !== '', markPending);

const taken = (label: string, except: string | null = null) => variants.value.some((variant) => variant !== except && sameVariant(variant, label));

async function change(persist: (() => Promise<unknown>) | null | undefined, apply: () => void) {
    error.value = null;
    if (!persist) apply();
    else if (!(await run(persist))) {
        error.value = saveErrors.value['save'];
        return false;
    }
    return true;
}

async function add() {
    if (saving.value) return;
    const label = draft.value.trim();
    if (label === '') return;
    if (taken(label)) {
        error.value = t('products.categories.variants.duplicate', { variant: label });
        return;
    }
    draft.value = '';
    error.value = null;
    const persist = props.persistAdd;
    const added = await change(persist && (() => persist(label)), () => {
        variants.value = [...variants.value, label];
    });
    if (!added && draft.value === '') draft.value = label;
}

async function commit() {
    await confirmRenaming();
    if (editing.value !== null) {
        await nextTick();
        renameInput.value?.[0]?.focus();
        renameInput.value?.[0]?.scrollIntoView({ block: 'center' });
        return false;
    }
    if (saving.value) return draft.value.trim() === '';
    void add();
    if (draft.value.trim() === '') return true;
    draft.value = '';
    draftInput.value?.focus();
    draftInput.value?.scrollIntoView({ block: 'center' });
    return false;
}

defineExpose({ commit });

async function move(index: number, offset: number) {
    const giveBack = holdActive();
    const reordered = [...variants.value];
    [reordered[index], reordered[index + offset]] = [present(reordered[index + offset]), present(reordered[index])];
    variants.value = reordered;
    await nextTick();
    giveBack?.();
}

const isArchived = (variant: string) => archived.value.includes(variant);
const remove = (variant: string) => {
    const persist = props.persistRemove;
    return change(persist && (() => persist(variant)), () => {
        variants.value = variants.value.filter((existing) => existing !== variant);
        archived.value = archived.value.filter((existing) => existing !== variant);
    });
};
const toggleArchived = (variant: string) => {
    const persist = props.persistArchive;
    return change(persist && (() => persist(variant, !isArchived(variant))), () => {
        archived.value = isArchived(variant) ? archived.value.filter((existing) => existing !== variant) : [...archived.value, variant];
    });
};

async function startRenaming(variant: string) {
    editing.value = variant;
    newLabel.value = variant;
    error.value = null;
    renameError.value = null;
    await nextTick();
    renameInput.value?.[0]?.focus();
}

function stopRenaming() {
    editing.value = null;
    renameError.value = null;
}

async function cancelRenaming() {
    const index = editing.value === null ? -1 : variants.value.indexOf(editing.value);
    stopRenaming();
    await nextTick();
    list.value?.children[index]?.querySelector<HTMLElement>('.category-variants__edit')?.focus();
}

let renaming: Promise<void> | null = null;

function confirmRenaming() {
    renaming ??= applyRename().finally(() => (renaming = null));
    return renaming;
}

async function applyRename() {
    if (editing.value === null || saving.value) return;
    const from = editing.value;
    const to = newLabel.value.trim();
    if (to === '' || to === from) {
        stopRenaming();
        return;
    }
    if (taken(to, from)) {
        renameError.value = t('products.categories.variants.duplicate', { variant: to });
        return;
    }
    renameError.value = null;
    const renamed = await run(async () => {
        await props.rename(from, to);
        variants.value = variants.value.map((variant) => (variant === from ? to : variant));
        archived.value = archived.value.map((variant) => (variant === from ? to : variant));
    });
    if (renamed) stopRenaming();
    else renameError.value = saveErrors.value['save'];
}
</script>

<template>
    <div class="category-variants">
        <ol v-if="variants.length" ref="list" class="category-variants__list">
            <li v-for="(variant, index) in variants" :key="variant" :class="['category-variants__row', { 'category-variants__row--archived': isArchived(variant), 'category-variants__row--editing': editing === variant }]">
                <template v-if="editing === variant">
                    <input
                        ref="renameInput"
                        v-model="newLabel"
                        type="text"
                        maxlength="100"
                        class="control category-variants__rename"
                        :aria-label="t('products.categories.variants.newLabel', { variant })"
                        :disabled="saving"
                        :aria-invalid="renameError ? 'true' : undefined"
                        @keydown.enter.prevent="confirmRenaming"
                        @keydown.esc.prevent.stop="cancelRenaming"
                        @blur="confirmRenaming"
                    >
                    <IconButton :icon="Check" :label="t('products.categories.variants.confirmRename', { variant })" :disabled="saving" @click="confirmRenaming" @keydown.esc.prevent.stop="cancelRenaming" />
                    <IconButton :icon="X" :label="t('common.cancel')" :disabled="saving" @mousedown.prevent @click="stopRenaming" @keydown.esc.prevent.stop="cancelRenaming" />
                    <FieldError v-if="renameError" class="category-variants__rename-error">{{ renameError }}</FieldError>
                </template>
                <template v-else>
                    <span class="category-variants__label">{{ variant }} <StatusBadge v-if="isArchived(variant)" :icon="Archive">{{ t('products.categories.variants.archived') }}</StatusBadge></span>
                    <template v-if="sortable">
                        <IconButton :icon="ChevronUp" :label="t('products.categories.variants.moveUp', { variant })" :disabled="index === 0" @click="move(index, -1)" />
                        <IconButton :icon="ChevronDown" :label="t('products.categories.variants.moveDown', { variant })" :disabled="index === variants.length - 1" @click="move(index, 1)" />
                    </template>
                    <IconButton class="category-variants__edit" :icon="Pencil" :label="t('products.categories.variants.rename', { variant })" @click="startRenaming(variant)" />
                    <IconButton
                        :icon="isArchived(variant) ? ArchiveRestore : Archive"
                        :label="t(isArchived(variant) ? 'products.categories.variants.restore' : 'products.categories.variants.archive', { variant })"
                        :disabled="saving"
                        @click="toggleArchived(variant)"
                    />
                    <ConfirmButton
                        v-if="persistRemove"
                        destructive
                        :icon="Trash2"
                        :label="t('products.categories.variants.remove', { variant })"
                        :message="t('products.categories.variants.removeMessage', { variant })"
                        @confirm="remove(variant)"
                    />
                    <IconButton v-else :icon="Trash2" variant="danger" :label="t('products.categories.variants.remove', { variant })" :disabled="saving" @click="remove(variant)" />
                </template>
            </li>
        </ol>
        <div class="category-variants__new">
            <input
                ref="draftInput"
                v-model="draft"
                class="control"
                type="text"
                maxlength="100"
                :placeholder="t('products.categories.variants.placeholder')"
                :aria-label="t('products.categories.variants.newVariant')"
                :data-commit-before-click="persistAdd ? null : ''"
                @input="error = null"
                @keydown.enter.prevent="add"
                @blur="persistAdd || add()"
            >
            <IconButton :icon="Plus" :label="t('products.categories.variants.add')" @click="add" />
        </div>
        <FieldError v-if="error">{{ error }}</FieldError>
    </div>
</template>

<style scoped>
.category-variants { display: flex; flex-direction: column; gap: var(--space-2); }
.category-variants__list { margin: 0; padding: 0; list-style: none; border: 0.0625rem solid var(--color-border); border-radius: var(--radius); }

.category-variants__row {
    display: flex;
    align-items: center;
    gap: var(--space-1);
    min-height: 2.5rem;
    padding: var(--space-1) var(--space-1) var(--space-1) var(--space-3);
    border-top: 0.0625rem solid var(--color-border);
}

.category-variants__row:first-child { border-top: none; }
.category-variants__row--editing { flex-wrap: wrap; }
.category-variants__rename-error { flex-basis: 100%; }
.category-variants__label { display: flex; flex: 1; align-items: center; gap: var(--space-2); min-width: 0; overflow-wrap: anywhere; color: var(--color-ink); }
.category-variants__row--archived .category-variants__label { color: var(--color-muted); }
.category-variants .category-variants__rename { flex: 1; min-height: 2rem; padding: var(--space-1) var(--space-2); }
.category-variants__new { display: flex; align-items: center; gap: var(--space-2); }
.category-variants__new input { flex: 1; }
</style>
