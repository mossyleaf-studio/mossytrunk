<script setup lang="ts">
import { ConfigProvider, TooltipProvider } from 'reka-ui';
import AccountMenu from '../components/layout/AccountMenu.vue';
import SidebarNav from '../components/layout/SidebarNav.vue';
import LoadFailure from '../components/ui/LoadFailure.vue';
import ToastHost from '../components/ui/ToastHost.vue';
import { useRootTheme } from '../composables/useRootTheme.ts';
import { useTheme } from '../../application/useTheme.ts';
import { intlLocale } from '../../i18n/locale.js';

defineProps<{ title: string; failure?: Error | null }>();
const emit = defineEmits<{ retry: [] }>();

const { theme, startPage } = useTheme();
startPage();
useRootTheme(theme);
</script>

<template>
    <ConfigProvider :locale="String(intlLocale())">
        <TooltipProvider :delay-duration="400">
            <div class="app-layout">
                <aside class="app-layout__sidebar">
                    <a class="app-layout__brand" href="/">mossytrunk</a>
                    <SidebarNav />
                    <AccountMenu />
                </aside>

                <main class="app-layout__main">
                    <header class="app-layout__heading">
                        <div v-if="$slots['back']" class="app-layout__back"><slot name="back" /></div>
                        <div class="app-layout__row">
                            <div class="app-layout__titles">
                                <div class="app-layout__titleline">
                                    <h1 class="app-layout__title">{{ title }}</h1>
                                    <slot name="badge" />
                                </div>
                                <div v-if="$slots['meta']" class="app-layout__meta"><slot name="meta" /></div>
                            </div>
                            <div class="app-layout__actions"><slot name="actions" /></div>
                        </div>
                    </header>
                    <LoadFailure v-if="failure" :error="failure" :linked="Boolean($slots['back'])" @retry="emit('retry')" />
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
    margin-bottom: var(--space-5);
    padding-bottom: var(--space-4);
    border-bottom: 0.0625rem solid var(--color-border);
}

.app-layout__back { margin-bottom: var(--space-2); font-size: var(--font-size-md); }
.app-layout__back :deep(a) { color: var(--color-muted); text-decoration: none; }
.app-layout__back :deep(a:hover) { color: var(--color-ink); }
.app-layout__row { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-4); }
.app-layout__titles { flex: 1 1 16rem; max-width: 100%; min-width: 0; }
.app-layout__titleline { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.app-layout__title { margin: 0; overflow-wrap: anywhere; }
.app-layout__meta { margin-top: var(--space-2); color: var(--color-muted); font-size: var(--font-size-md); overflow-wrap: anywhere; }
.app-layout__actions { display: flex; flex: 0 1 auto; gap: var(--space-2); flex-wrap: wrap; align-items: center; }
.app-layout__actions :deep(.button--delete) { margin-right: var(--space-4); }

@media (max-width: 53.75rem) {
    .app-layout { grid-template-columns: minmax(0, 1fr); }
    .app-layout__row { flex-direction: column; flex-wrap: nowrap; gap: var(--space-3); }
    .app-layout__titles { flex: none; }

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

.app-layout__main:has(.selection-bar) {
    padding-bottom: calc(var(--selection-bar-size, var(--selection-bar-height)) + 2 * var(--space-4) + env(safe-area-inset-bottom));
}
</style>
