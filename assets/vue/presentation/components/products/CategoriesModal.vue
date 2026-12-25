<script setup>
import { computed, ref, watch } from 'vue';
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BackButton from '../ui/BackButton.vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseModal from '../ui/BaseModal.vue';
import EmptyState from '../ui/EmptyState.vue';
import CategoryForm from './CategoryForm.vue';
import CategoryList from './CategoryList.vue';
import { useCategoryWrites } from '../../../application/useCategoryWrites.ts';
import { nextCategoryColor } from '../../composables/useCategoryColor.ts';
import { useMutation } from '../../../application/useMutation.ts';

const props = defineProps({
    categories: { type: Array, required: true },
});
const emit = defineEmits(['saved', 'renamed', 'changed']);
const open = defineModel('open', { type: Boolean, required: true });
const { create, update, archive, restore, remove, renameVariant, suggestCode } = useCategoryWrites();
const { t } = useI18n();
const { run } = useMutation();

const activeCategories = computed(() => props.categories.filter((category) => !category.archived));
const archivedCategories = computed(() => props.categories.filter((category) => category.archived));

async function change(action, category, message) {
    if (await run(() => action(category.id), t(message, { name: category.name }))) emit('changed');
}

const onArchive = (category) => change(archive, category, 'products.toast.categoryArchived');
const onRestore = (category) => change(restore, category, 'products.toast.categoryRestored');
const onRemove = (category) => change(remove, category, 'products.toast.categoryRemoved');

const NEW = 'new';
const editing = ref(null);

watch(open, (isOpen) => {
    if (isOpen) editing.value = null;
});

const title = computed(() => {
    if (!editing.value) return t('products.page.categories');
    return t(editing.value === NEW ? 'products.categories.new' : 'products.categories.editTitle');
});

const submit = (payload) => (editing.value === NEW ? create(payload) : update(editing.value.id, payload));

function onSaved(name) {
    emit('saved', name, editing.value === NEW);
    editing.value = null;
}
</script>

<template>
    <BaseModal v-model:open="open" size="lg" :context="editing?.name" :title="title">
        <Transition name="step" mode="out-in">
            <div v-if="!editing" key="list" class="categories-modal__step">
                <p class="categories-modal__intro">{{ t('products.categories.intro') }}</p>
                <CategoryList v-if="activeCategories.length" :categories="activeCategories" @edit="editing = $event" @archive="onArchive" @remove="onRemove" />
                <EmptyState v-else>{{ t('products.categories.empty') }}</EmptyState>
                <div class="actions-row">
                    <BaseButton variant="secondary" @click="editing = NEW"><Plus size="1rem" aria-hidden="true" /> {{ t('products.categories.add') }}</BaseButton>
                </div>
                <section v-if="archivedCategories.length" class="categories-modal__archived" aria-labelledby="archived-categories-title">
                    <h3 id="archived-categories-title" class="eyebrow">{{ t('products.categories.archivedTitle') }}</h3>
                    <p class="categories-modal__intro">{{ t('products.categories.archivedHint') }}</p>
                    <CategoryList :categories="archivedCategories" @restore="onRestore" @remove="onRemove" />
                </section>
            </div>
            <div v-else :key="editing === NEW ? NEW : editing.id" class="categories-modal__step">
                <BackButton @click="editing = null">{{ t('products.categories.all') }}</BackButton>
                <CategoryForm
                    :category="editing === NEW ? null : editing"
                    :categories="categories"
                    :rename-variant="renameVariant"
                    :suggest-code="suggestCode"
                    :default-color="nextCategoryColor(categories)"
                    :submit="submit"
                    @saved="onSaved"
                    @renamed="emit('renamed')"
                    @cancel="editing = null"
                />
            </div>
        </Transition>
    </BaseModal>
</template>

<style scoped>
.categories-modal__step { display: flex; flex-direction: column; gap: var(--space-4); }
.categories-modal__intro { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.categories-modal__archived { display: flex; flex-direction: column; gap: var(--space-2); padding-top: var(--space-4); border-top: 0.0625rem solid var(--color-border); }
</style>
