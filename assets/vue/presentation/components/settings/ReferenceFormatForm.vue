<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { RotateCcw } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import Notice from '../ui/Notice.vue';
import ReferenceTokens from './ReferenceTokens.vue';
import ServiceOptions from './ServiceOptions.vue';
import { useDebouncedQuery } from '../../../application/useDebouncedQuery.ts';
import { describeError } from '../../../application/describeError.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { ReferenceFormat } from '../../../domain/referenceFormat.ts';

const PREVIEW_DELAY = 250;

const { t } = useI18n();

const props = defineProps<{
    format: ReferenceFormat;
    preview: (kind: string, template: string) => Promise<string>;
    change: (kind: string, template: string, renumber: boolean) => Promise<{ renamed: number }>;
}>();
const emit = defineEmits<{ saved: [renamed: number]; cancel: [] }>();

const template = ref(props.format.template);
const scope = ref('future');
const { saving, errors, run } = useFormSubmit('template');
const input = ref<HTMLInputElement | null>(null);
const previewError = ref<string | null>(null);

const kindLabel = computed(() => t(`settings.references.kinds.${props.format.kind}`));
const renumbering = computed(() => scope.value === 'existing');
const scopes = computed(() => [
    { value: 'future', label: 'settings.references.scope.future.label', description: 'settings.references.scope.future.description' },
    {
        value: 'existing',
        label: 'settings.references.scope.existing.label',
        description: `settings.references.scope.existing.description.${props.format.kind}`,
        count: props.format.existing,
    },
]);

const { result: example } = useDebouncedQuery(template, () => props.preview(props.format.kind, template.value), {
    delay: PREVIEW_DELAY,
    initial: props.format.example,
    onSettled: ({ error }) => {
        previewError.value = error ? describeError(error).message : null;
    },
});

async function insert(placeholder: string) {
    const field = input.value;
    const start = field?.selectionStart ?? template.value.length;
    const end = field?.selectionEnd ?? start;
    template.value = `${template.value.slice(0, start)}${placeholder}${template.value.slice(end)}`;
    await nextTick();
    field?.focus();
    field?.setSelectionRange(start + placeholder.length, start + placeholder.length);
}

async function onSubmit() {
    await run(async () => {
        const { renamed } = await props.change(props.format.kind, template.value, renumbering.value);
        emit('saved', renamed);
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => [template.value, scope.value]);
</script>

<template>
    <form class="reference-format-form" novalidate @submit.prevent="renumbering || onSubmit()">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormField :label="t('settings.references.form.template')" :error="errors['template'] ?? previewError ?? undefined" :hint="t('settings.references.form.templateHint')">
                <input ref="input" v-model="template" type="text" class="reference-format-form__input" autocomplete="off" spellcheck="false">
            </FormField>
            <p class="reference-format-form__example" aria-live="polite">
                {{ t('settings.references.example') }} <strong>{{ example ?? '—' }}</strong>
            </p>

            <FormField as="group" :label="t('settings.references.form.tokens')" :hint="t('settings.references.form.tokensHint')">
                <ReferenceTokens :tokens="format.tokens" @insert="insert" />
            </FormField>
            <button v-if="template !== format.defaultTemplate" type="button" class="reference-format-form__restore" @click="template = format.defaultTemplate">
                <RotateCcw size="0.875rem" aria-hidden="true" /> {{ t('settings.references.form.restore') }} <code>{{ format.defaultTemplate }}</code>
            </button>

            <FormField v-if="format.existing > 0" as="group" :label="t('settings.references.form.scope')">
                <ServiceOptions v-model="scope" :label="t('settings.references.form.scope')" :options="scopes" />
            </FormField>
            <Notice v-if="renumbering && format.kind === 'product'" class="reference-format-form__warning">
                {{ t('settings.references.form.skuWarning') }}
            </Notice>

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <ConfirmButton
                    v-if="renumbering"
                    destructive
                    :label="t('settings.references.form.save')"
                    :title="t('settings.references.form.renumberTitle', { kind: kindLabel })"
                    :confirm-label="t('settings.references.form.renumber', { kind: kindLabel })"
                    :message="t('settings.references.form.renumberMessage')"
                    variant="primary"
                    @confirm="onSubmit"
                />
                <BaseButton v-else type="submit" :loading="saving">{{ t('settings.references.form.save') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.reference-format-form { display: flex; flex-direction: column; gap: var(--space-4); }
.reference-format-form__input { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
.reference-format-form__example { margin: calc(-1 * var(--space-2)) 0 0; color: var(--color-muted); font-size: var(--font-size-md); }
.reference-format-form__example strong { color: var(--color-ink); font-weight: 500; overflow-wrap: anywhere; }

.reference-format-form__restore {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    align-self: flex-start;
    padding: 0;
    border: 0;
    background: none;
    color: var(--color-accent);
    font: inherit;
    font-size: var(--font-size-sm);
    cursor: pointer;
}

.reference-format-form__restore code { color: var(--color-muted); }
.reference-format-form__warning svg { flex: none; color: var(--color-warning); }

.reference-format-form__warning {
    display: flex;
    align-items: flex-start;
    gap: var(--space-2);
    color: var(--color-ink);
    font-size: var(--font-size-sm);
    line-height: 1.4;
}
</style>
