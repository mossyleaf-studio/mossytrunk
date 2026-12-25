<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import FormError from './FormError.vue';
import type { FieldErrors } from '../../composables/useFormSubmit.ts';

const props = withDefaults(defineProps<{ errors: FieldErrors; submits?: number | null | undefined }>(), { submits: null });
const { t } = useI18n();
const root = ref<HTMLElement | null>(null);
const box = ref<HTMLElement | null>(null);
const unshown = ref<string[] | null>(null);

const fields = computed(() => Object.entries(props.errors).flatMap(([key, message]) => (key !== 'form' && message ? [message] : [])));
const messages = computed(() => [...new Set([props.errors['form'], ...(unshown.value ?? [])].filter((message): message is string => Boolean(message)))]);
const shownCount = ref(0);

const scope = () => root.value?.closest('form') ?? root.value?.parentElement;
const alerts = () => [...(scope()?.querySelectorAll('[role="alert"], [aria-live]') ?? [])].filter((alert) => !root.value?.contains(alert));

async function rendered() {
    await nextTick();
    await new Promise((resolve) => requestAnimationFrame(resolve));
}

async function findUnshown() {
    unshown.value = null;
    shownCount.value = 0;
    if (fields.value.length === 0) return;
    await rendered();
    const left = alerts().map((alert) => (alert.textContent ?? '').trim());
    const shown = new Set<number>();
    unshown.value = fields.value.filter((message) => {
        const found = left.findIndex((text) => text.includes(message.trim()));
        if (found === -1) return true;
        left[found] = (left[found] ?? '').replace(message.trim(), '');
        shown.add(found);
        return false;
    });
    shownCount.value = shown.size;
}

function see(element: Element) {
    element.scrollIntoView?.({ block: 'center' });
}

async function reveal() {
    if (!props.errors['form'] && fields.value.length === 0) return;
    await rendered();
    await nextTick();
    const field = scope()?.querySelector('.form-field--invalid');
    const slot = field?.querySelector('.form-field__control');
    const control = slot?.querySelector<HTMLElement>(':is(input, textarea):not(:disabled, [type="hidden"], [aria-hidden="true"])')
        ?? slot?.querySelector<HTMLElement>(':is(button, [role="combobox"]):not(:disabled)');
    if (field && control) {
        control.focus({ preventScroll: true });
        const opening = field.closest('.form-disclosure__content')?.getAnimations?.() ?? [];
        await Promise.allSettled(opening.map((animation) => animation.finished));
        see(field.querySelector('[role="alert"]') ?? field);
        return;
    }
    const shown = alerts().find((alert) => fields.value.some((message) => (alert.textContent ?? '').includes(message.trim())));
    if (shown) {
        see(shown);
    } else if (box.value) {
        box.value.focus({ preventScroll: true });
        see(box.value);
    }
}

watch(() => JSON.stringify(props.errors), findUnshown, { flush: 'post', immediate: true });
watch(() => props.submits ?? props.errors, reveal, { flush: 'post' });
</script>

<template>
    <div ref="root" class="form-errors">
        <div v-if="messages.length" ref="box" class="form-errors__messages" tabindex="-1">
            <FormError v-for="message in messages" :key="message">{{ message }}</FormError>
        </div>
        <FormError v-else-if="shownCount > 0">{{ t('ui.form.errorSummary', { count: shownCount }, shownCount) }}</FormError>
    </div>
</template>

<style scoped>
.form-errors { display: contents; }
.form-errors__messages { display: flex; flex-direction: column; gap: var(--space-2); }
</style>
