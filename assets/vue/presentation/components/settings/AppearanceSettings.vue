<script setup lang="ts">
import { computed } from 'vue';
import { RadioGroupItem, RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseColorPicker from '../ui/BaseColorPicker.vue';
import { useTheme } from '../../../application/useTheme.ts';
import { useToast } from '../../../application/useToast.ts';
import { THEMES, presetOf, themeNamed } from '../../../domain/theme.ts';
import type { Theme } from '../../../domain/theme.ts';

const { t } = useI18n();
const toast = useToast();
const { theme, preview, choose } = useTheme();

const preset = computed(() => presetOf(theme.value));

function save(next: Theme | undefined) {
    if (!next) return;
    const saving = choose(next);
    if (saving) void toast.attempt(() => saving, t('settings.appearance.saved'));
}

const previewColor = (key: keyof Theme, color: string) => preview({ ...theme.value, [key]: color.toLowerCase() });

const pick = (name: string) => save(themeNamed(name));
</script>

<template>
    <div class="appearance">
        <RadioGroupRoot :model-value="preset" class="appearance__themes" :aria-label="t('settings.appearance.themesLabel')" @update:model-value="(name) => pick(String(name))">
            <RadioGroupItem v-for="option in THEMES" :key="option.name" :value="option.name" class="appearance__theme">
                <span class="appearance__sample" :style="{ background: option.background }" aria-hidden="true">
                    <span class="appearance__sample-accent" :style="{ background: option.accent }" />
                </span>
                <span class="appearance__name">{{ t(`settings.appearance.themes.${option.name}`) }}</span>
            </RadioGroupItem>
        </RadioGroupRoot>
        <div class="appearance__colors">
            <div class="appearance__color">
                <span class="eyebrow" aria-hidden="true">{{ t('settings.appearance.background') }}</span>
                <BaseColorPicker
                    :model-value="theme.background"
                    :label="t('settings.appearance.background')"
                    @update:model-value="previewColor('background', $event)"
                    @commit="save(theme)"
                />
            </div>
            <div class="appearance__color">
                <span class="eyebrow" aria-hidden="true">{{ t('settings.appearance.accent') }}</span>
                <BaseColorPicker
                    :model-value="theme.accent"
                    :label="t('settings.appearance.accent')"
                    @update:model-value="previewColor('accent', $event)"
                    @commit="save(theme)"
                />
            </div>
        </div>
    </div>
</template>

<style scoped>
.appearance { display: flex; flex-direction: column; gap: var(--space-5); }
.appearance__themes { display: grid; grid-template-columns: repeat(auto-fill, minmax(8rem, 1fr)); gap: var(--space-3); }

.appearance__theme {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    padding: var(--space-2);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius);
    background: var(--color-surface);
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
    transition: border-color var(--transition), background var(--transition);
}

.appearance__theme:hover { border-color: var(--color-border-strong); }
.appearance__theme[data-state='checked'] { border-color: var(--color-accent); background: var(--color-accent-soft); }

.appearance__sample {
    display: flex;
    align-items: flex-end;
    height: 3rem;
    padding: var(--space-2);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius-inner);
}

.appearance__sample-accent { width: 40%; height: 0.5rem; border-radius: var(--radius-sm); }
.appearance__name { font-size: var(--font-size-md); font-weight: 500; color: var(--color-ink); }

.appearance__colors { display: flex; flex-wrap: wrap; gap: var(--space-5); }
.appearance__color { display: flex; flex-direction: column; gap: var(--space-2); }
</style>
