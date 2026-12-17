<script setup>
import { ConfigProvider, TooltipProvider } from 'reka-ui';
import AccountMenu from '../components/layout/AccountMenu.vue';
import SidebarNav from '../components/layout/SidebarNav.vue';
import LoadFailure from '../components/ui/LoadFailure.vue';
import ToastHost from '../components/ui/ToastHost.vue';
import { intlLocale } from '../i18n/locale.js';

defineProps({
    title: { type: String, required: true },
    failure: { type: Error, default: null },
});
const emit = defineEmits(['retry']);
</script>

<template>
    <ConfigProvider :locale="intlLocale()">
        <TooltipProvider :delay-duration="400">
            <div class="app-layout">
                <aside class="app-layout__sidebar">
                    <a class="app-layout__brand" href="/">mossytrunk</a>
                    <SidebarNav />
                    <AccountMenu />
                </aside>

                <main class="app-layout__main">
                    <header class="app-layout__heading">
                        <div class="app-layout__titles">
                            <div v-if="$slots.back" class="app-layout__back"><slot name="back" /></div>
                            <h1 class="app-layout__title">{{ title }}</h1>
                        </div>
                        <div class="app-layout__actions"><slot name="actions" /></div>
                    </header>
                    <LoadFailure v-if="failure" :error="failure" @retry="emit('retry')"><slot name="back" /></LoadFailure>
                    <slot />
                </main>

                <ToastHost />
            </div>
        </TooltipProvider>
    </ConfigProvider>
</template>

<style scoped>
.app-layout {
    display: grid;
    grid-template-columns: var(--sidebar-width) minmax(0, 1fr);
    align-content: start;
    min-height: 100vh;
}

.app-layout__sidebar {
    position: sticky;
    top: 0;
    height: 100vh;
    display: flex;
    flex-direction: column;
    gap: var(--space-6);
    padding: var(--space-6) var(--space-4);
    background: var(--color-sidebar);
    border-right: 0.0625rem solid var(--color-border);
}

.app-layout__brand {
    padding: 0 var(--space-3);
    font-family: var(--font-display);
    font-size: 1.6rem;
    line-height: 1;
    color: var(--color-ink);
    text-decoration: none;
}

.app-layout__main {
    min-width: 0;
    overflow-x: clip;
    padding: var(--space-6) var(--space-7);
}

.app-layout__heading {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: var(--space-4);
    flex-wrap: wrap;
    margin-bottom: var(--space-5);
    padding-bottom: var(--space-4);
    border-bottom: 0.0625rem solid var(--color-border);
}

.app-layout__back { margin-bottom: var(--space-2); font-size: var(--font-size-md); }
.app-layout__back :deep(a) { color: var(--color-muted); text-decoration: none; }
.app-layout__back :deep(a:hover) { color: var(--color-ink); }
.app-layout__title { margin: 0; }
.app-layout__actions { display: flex; gap: var(--space-2); flex-wrap: wrap; }

@media (max-width: 53.75rem) {
    .app-layout { grid-template-columns: minmax(0, 1fr); }

    .app-layout__sidebar {
        position: static;
        height: auto;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: var(--space-2) var(--space-3);
        padding: var(--space-3) var(--space-4) 0;
        border-right: none;
        border-bottom: 0.0625rem solid var(--color-border);
    }

    .app-layout__main { padding: var(--space-4); }
}
</style>
