<script setup lang="ts" generic="Value extends string">
import type { OrNone } from '../../../domain/orNone.ts';
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Plus } from '@lucide/vue';
import BaseButton from './BaseButton.vue';
import BaseSelect from './BaseSelect.vue';
import FieldError from './FieldError.vue';
import IconButton from './IconButton.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';

const props = withDefaults(defineProps<{
    options: { value: Value; label: string; disabled?: boolean }[];
    modelValue?: OrNone<Value> | undefined;
    create: (name: string) => Promise<{ id: Value }>;
    label: string;
    placeholder: string;
    createLabel: string;
    nameLabel: string;
    namePlaceholder?: string;
    nameRequired?: string | null | undefined;
}>(), { modelValue: '', namePlaceholder: '', nameRequired: null });
const emit = defineEmits<{ creating: []; 'update:modelValue': [value: Value] }>();
const { t } = useI18n();

const creating = ref(false);
const newName = ref('');
const error = ref<string | null | undefined>(null);
const picker = ref<HTMLElement | null>(null);
const { saving, errors, run } = useFormSubmit('name');
const vFocus = { mounted: (element: HTMLElement) => element.focus() };

function start() {
    creating.value = true;
    emit('creating');
}

function close() {
    creating.value = false;
    newName.value = '';
    error.value = null;
}

async function confirm() {
    if (props.nameRequired && newName.value.trim() === '') {
        error.value = props.nameRequired;
        return;
    }
    error.value = null;
    let created: { id: Value } | undefined;
    if (await run(async () => { created = await props.create(newName.value); }) && created) {
        emit('update:modelValue', created.id);
        close();
    } else {
        error.value = errors.value['name'] ?? Object.values(errors.value)[0];
    }
}

async function cancel() {
    close();
    await nextTick();
    picker.value?.querySelector<HTMLElement>('.icon-button')?.focus();
}
</script>

<template>
    <div class="creatable-select">
        <div v-if="!creating" ref="picker" class="creatable-select__pick">
            <BaseSelect :model-value="modelValue" @update:model-value="emit('update:modelValue', $event)" :options="options" :placeholder="placeholder" :aria-label="label" />
            <IconButton :icon="Plus" :label="createLabel" @click="start" />
        </div>
        <div v-else class="creatable-select__create" @keydown.esc.prevent.stop="cancel">
            <input
                v-model="newName"
                v-focus
                class="control"
                type="text"
                :placeholder="namePlaceholder"
                :aria-label="nameLabel"
                @keydown.enter.prevent="confirm"
            >
            <slot name="extra" />
            <div class="actions-row">
                <BaseButton variant="ghost" @click="cancel">{{ t('common.cancel') }}</BaseButton>
                <BaseButton variant="secondary" :loading="saving" @click="confirm">{{ t('common.create') }}</BaseButton>
            </div>
        </div>
        <FieldError v-if="error">{{ error }}</FieldError>
    </div>
</template>

<style scoped>
.creatable-select { display: flex; flex-direction: column; gap: var(--space-1); }
.creatable-select__pick { display: flex; align-items: center; gap: var(--space-2); }
.creatable-select__pick > :first-child { flex: 1; min-width: 0; }
.creatable-select__create { display: flex; flex-direction: column; gap: var(--space-3); padding: var(--space-3); border-radius: var(--radius); background: var(--color-bg); }
</style>
