<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import BaseModal from '../ui/BaseModal.vue';
import ReleaseEditor from './ReleaseEditor.vue';
import { useReleaseActions } from '../../../application/useReleaseActions.ts';
import type { Release } from '../../../domain/planning.ts';

const props = defineProps<{ release: Release | undefined; reload: () => unknown }>();
const emit = defineEmits<{ saved: [] }>();
const open = defineModel<boolean>('open', { required: true });
const { t } = useI18n();
const { saved } = useReleaseActions({ reload: () => props.reload() });

async function onSaved() {
    open.value = false;
    if (!props.release) return;
    await saved(props.release.owner.name, false);
    emit('saved');
}
</script>

<template>
    <BaseModal v-model:open="open" :context="release?.owner.name" :title="t('planning.form.editTitle')">
        <ReleaseEditor v-if="release" :owner="release.owner" :release="release" @saved="onSaved" @cancel="open = false" />
    </BaseModal>
</template>
