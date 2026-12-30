<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../../layouts/AppLayout.vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseModal from '../ui/BaseModal.vue';
import EventEditor from './EventEditor.vue';
import { useEvents } from '../../../application/useEvents.ts';
import { slideFromLeftPage } from '../../composables/sharedMotion.ts';
import { useEventsViews } from '../../composables/useEventsViews.ts';
import { useSaved } from '../../../application/useSaved.ts';

const props = defineProps<{ view: 'list' | 'calendar'; reload: () => Promise<unknown> }>();
const { t } = useI18n();
const { create } = useEvents();
const done = useSaved({ reload: () => props.reload() });
const { askedNew, views } = useEventsViews();
const modalOpen = ref(askedNew);

const switcher = ref<HTMLElement | null>(null);

onMounted(() => {
    const current = switcher.value?.querySelector<HTMLElement>('[aria-current="page"]');
    if (current) slideFromLeftPage(current);
});

async function onSaved(name: string) {
    modalOpen.value = false;
    await done(t('events.page.created', { name }));
}
</script>

<template>
    <AppLayout :title="t('events.page.title')">
        <template #actions>
            <nav ref="switcher" data-slide-across class="segmented" :aria-label="t('events.calendar.views')">
                <a v-for="each in views" :key="each.view" class="segmented__item events-layout__view" :href="each.href" :aria-current="each.view === view ? 'page' : undefined">{{ t(each.label) }}</a>
            </nav>
            <BaseButton @click="modalOpen = true">{{ t('events.page.new') }}</BaseButton>
        </template>

        <slot />

        <BaseModal v-model:open="modalOpen" :title="t('events.page.new')">
            <EventEditor :submit="create" @saved="onSaved" @cancel="modalOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.events-layout__view { display: inline-flex; align-items: center; justify-content: center; text-decoration: none; }
.events-layout__view[aria-current="page"] { color: var(--color-ink); font-weight: 600; }
.events-layout__view[aria-current="page"]::before { background: var(--color-border); }
</style>
