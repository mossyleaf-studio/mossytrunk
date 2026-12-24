<script setup lang="ts">
import { ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseSwitch from '../ui/BaseSwitch.vue';
import { useProductPagePreference } from '../../../composables/useProductPagePreference.ts';
import { useMutation } from '../../../composables/useMutation.ts';

const { t } = useI18n();
const { run, busy } = useMutation();
const { saved, choose } = useProductPagePreference();

const id = useId();
const hintId = useId();
const on = ref(saved);

async function save(next: boolean) {
    if (busy.value) return;
    on.value = next;
    if (!(await run(() => choose(next), t('settings.display.saved')))) on.value = !next;
}
</script>

<template>
    <div class="display-settings">
        <div>
            <label :for="id" class="display-settings__label">{{ t('settings.display.productPage') }}</label>
            <p :id="hintId" class="display-settings__hint">{{ t('settings.display.productPageHint') }}</p>
        </div>
        <BaseSwitch :id="id" :model-value="on" :aria-describedby="hintId" @update:model-value="save" />
    </div>
</template>

<style scoped>
.display-settings { display: flex; align-items: center; justify-content: space-between; gap: var(--space-5); }
.display-settings__label { font-weight: 600; color: var(--color-ink); }
.display-settings__hint { margin: var(--space-1) 0 0; color: var(--color-muted); font-size: var(--font-size-md); }
</style>
