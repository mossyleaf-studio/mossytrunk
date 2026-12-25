<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import PageHelp from '../components/layout/PageHelp.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import SalesChannelForm from '../components/channels/SalesChannelForm.vue';
import SalesChannels from '../components/channels/SalesChannels.vue';
import { useSalesChannels } from '../../application/useSalesChannels.ts';
import { useServices } from '../../application/useServices.ts';
import { useSaved } from '../../application/useSaved.ts';
import type { SalesChannel } from '../../domain/channel.ts';
import type { ChannelPayload } from '../../domain/channelPayload.ts';
import { useMutation } from '../../application/useMutation.ts';

const { t } = useI18n();
const salesChannels = useSalesChannels();
const services = useServices();
const { loadError } = salesChannels;
const reload = () => salesChannels.load();
const { run } = useMutation({ reload });
const done = useSaved({ reload });

const editing = ref<SalesChannel>();
const modalOpen = ref(false);

function open(channel?: SalesChannel) {
    editing.value = channel;
    modalOpen.value = true;
}

const save = (payload: ChannelPayload) => (editing.value ? salesChannels.update(editing.value.id, payload) : salesChannels.create(payload));

async function onSaved(name: string) {
    modalOpen.value = false;
    await done(t(editing.value ? 'channels.updated' : 'channels.created', { name }));
}

async function onRemoved(channel: SalesChannel) {
    await run(() => salesChannels.remove(channel.id), t('channels.removed', { name: channel.name }));
}

onMounted(() => Promise.all([salesChannels.load(), services.load()]));
</script>

<template>
    <AppLayout :title="t('channels.title')" :failure="loadError" @retry="reload">
        <template #actions>
            <BaseButton @click="open()"><Plus size="1rem" aria-hidden="true" /> {{ t('channels.add') }}</BaseButton>
        </template>
        <template #meta><PageHelp :summary="t('channels.subtitle')">{{ t('channels.intro') }}</PageHelp></template>

        <BaseCard>
            <SalesChannels v-if="salesChannels.channels.value.length" :channels="salesChannels.channels.value" @edit="open" @remove="onRemoved" />
            <EmptyState v-else-if="!loadError">{{ t('channels.empty') }}</EmptyState>
        </BaseCard>

        <BaseModal v-model:open="modalOpen" :context="editing?.name" :title="editing ? t('channels.editTitle') : t('channels.add')">
            <SalesChannelForm
                v-if="modalOpen"
                :key="editing?.id ?? 'new'"
                v-bind="editing ? { channel: editing } : {}"
                :services="services.services.value"
                :submit="save"
                @saved="onSaved"
                @cancel="modalOpen = false"
            />
        </BaseModal>
    </AppLayout>
</template>
