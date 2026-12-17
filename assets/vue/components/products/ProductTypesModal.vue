<script setup>
import { computed, ref, watch } from 'vue';
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BackButton from '../ui/BackButton.vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseModal from '../ui/BaseModal.vue';
import EmptyState from '../ui/EmptyState.vue';
import ProductTypeForm from './ProductTypeForm.vue';
import ProductTypeList from './ProductTypeList.vue';
import { useProductTypes } from '../../composables/useProductTypes.js';
import { nextTypeColor } from '../../composables/useTypeColor.js';
import { useMutation } from '../../composables/useMutation.js';

const emit = defineEmits(['saved', 'renamed', 'changed']);
const open = defineModel('open', { type: Boolean, required: true });
const { types, create, update, archive, restore, remove } = useProductTypes();
const { t } = useI18n();
const { run } = useMutation();

const activeTypes = computed(() => types.value.filter((type) => !type.archived));
const archivedTypes = computed(() => types.value.filter((type) => type.archived));

async function change(action, type, message) {
    if (await run(() => action(type.id), t(message, { name: type.name }))) emit('changed');
}

const onArchive = (type) => change(archive, type, 'products.toast.typeArchived');
const onRestore = (type) => change(restore, type, 'products.toast.typeRestored');
const onRemove = (type) => change(remove, type, 'products.toast.typeRemoved');

const NEW = 'new';
const editing = ref(null);
const dirty = ref(false);

watch(open, (isOpen) => {
    if (isOpen) editing.value = null;
});

const title = computed(() => {
    if (!editing.value) return t('products.page.types');
    return editing.value === NEW ? t('products.types.new') : t('products.types.edit', { name: editing.value.name });
});

const submit = (payload) => (editing.value === NEW ? create(payload.name, payload.color, payload.code, payload.variants, payload.prefixesNames) : update(editing.value.id, payload));

function onSaved(name) {
    emit('saved', name, editing.value === NEW);
    editing.value = null;
}
</script>

<template>
    <BaseModal v-model:open="open" :dirty="dirty" :title="title">
        <Transition name="step" mode="out-in">
            <div v-if="!editing" key="list" class="product-types-modal__step">
                <p class="product-types-modal__intro">{{ t('products.types.intro') }}</p>
                <ProductTypeList v-if="activeTypes.length" :types="activeTypes" @edit="editing = $event" @archive="onArchive" @remove="onRemove" />
                <EmptyState v-else>{{ t('products.types.empty') }}</EmptyState>
                <div class="actions-row">
                    <BaseButton variant="secondary" @click="editing = NEW"><Plus size="1rem" aria-hidden="true" /> {{ t('products.types.add') }}</BaseButton>
                </div>
                <section v-if="archivedTypes.length" class="product-types-modal__archived" aria-labelledby="archived-types-title">
                    <h3 id="archived-types-title" class="eyebrow">{{ t('products.types.archivedTitle') }}</h3>
                    <p class="product-types-modal__intro">{{ t('products.types.archivedHint') }}</p>
                    <ProductTypeList :types="archivedTypes" @restore="onRestore" @remove="onRemove" />
                </section>
            </div>
            <div v-else :key="editing === NEW ? NEW : editing.id" class="product-types-modal__step">
                <BackButton @click="editing = null">{{ t('products.types.all') }}</BackButton>
                <ProductTypeForm
                    v-model:dirty="dirty"
                    :type="editing === NEW ? null : editing"
                    :default-color="nextTypeColor(types)"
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
.product-types-modal__step { display: flex; flex-direction: column; gap: var(--space-4); }
.product-types-modal__intro { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.product-types-modal__archived { display: flex; flex-direction: column; gap: var(--space-2); padding-top: var(--space-4); border-top: 0.0625rem solid var(--color-border); }
</style>
