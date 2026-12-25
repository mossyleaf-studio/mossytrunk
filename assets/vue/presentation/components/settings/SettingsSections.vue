<script setup lang="ts">
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const sections = ['services', 'references', 'planning', 'mossydew', 'contributions', 'documents', 'appearance', 'display'];

function go(event: Event, id: string) {
    const section = document.getElementById(id);
    if (!section) return;
    event.preventDefault();
    section.scrollIntoView();
    section.focus({ preventScroll: true });
}
</script>

<template>
    <nav class="settings-sections" :aria-label="t('settings.sectionsLabel')">
        <ul class="settings-sections__list">
            <li v-for="id in sections" :key="id"><a :href="`#${id}`" @click="go($event, id)">{{ t(`settings.${id}.title`) }}</a></li>
        </ul>
        <a class="settings-sections__changelog" href="/settings/changelog">{{ t('settings.changelog') }}</a>
    </nav>
</template>

<style scoped>
.settings-sections {
    position: sticky;
    top: var(--space-4);
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    align-self: start;
    font-size: var(--font-size-md);
}

.settings-sections__list { display: flex; flex-direction: column; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.settings-sections a { color: var(--color-text); text-decoration: none; }
.settings-sections a:hover { color: var(--color-ink); text-decoration: underline; text-underline-offset: 0.1875rem; }
.settings-sections__changelog { padding-top: var(--space-4); border-top: 0.0625rem solid var(--color-border); color: var(--color-muted); }

@media (max-width: 40rem) {
    .settings-sections { position: static; order: 1; }
    .settings-sections__list { display: none; }
    .settings-sections__changelog { padding-top: 0; border-top: none; }
}
</style>
