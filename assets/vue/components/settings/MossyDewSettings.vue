<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import FormField from '../ui/FormField.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { useMossyDew } from '../../composables/useMossyDew.ts';
import { useMutation } from '../../composables/useMutation.ts';
import { formatDateTime } from '../../composables/useDate.ts';

const { t } = useI18n();
const mossyDew = useMossyDew();
const { link, projects, loadError, projectsError } = mossyDew;
const { run, busy } = useMutation({ reload: () => mossyDew.load() });
const token = ref('');
const options = computed(() => (projects.value ?? []).map((project) => ({ value: project.id, label: project.name })));

async function connect() {
    if (await run(() => mossyDew.connect(token.value), t('settings.mossydew.linked'))) token.value = '';
}

const choose = (projectId: string | number) => run(() => mossyDew.choose(String(projectId)), t('settings.mossydew.projectChosen'));
const disconnect = () => run(() => mossyDew.disconnect(), t('settings.mossydew.disconnected'));

onMounted(() => mossyDew.load());
</script>

<template>
    <BaseCard :title="t('settings.mossydew.title')">
        <p class="mossydew-settings__intro">{{ t('settings.mossydew.intro') }}</p>
        <LoadFailure v-if="loadError" :error="loadError" @retry="mossyDew.load" />
        <form v-else-if="link && !link.linked" class="mossydew-settings" @submit.prevent="connect">
            <FormField :label="t('settings.mossydew.token')" :hint="t('settings.mossydew.tokenHint')">
                <input v-model="token" type="password" autocomplete="off" required>
            </FormField>
            <div class="mossydew-settings__actions">
                <BaseButton type="submit" :loading="busy">{{ t('settings.mossydew.connect') }}</BaseButton>
            </div>
        </form>
        <div v-else-if="link" class="mossydew-settings">
            <LoadFailure v-if="projectsError" :error="projectsError" @retry="mossyDew.loadProjects" />
            <FormField v-else as="group" :label="t('settings.mossydew.project')" :hint="t('settings.mossydew.projectHint')">
                <BaseSelect
                    :model-value="link.projectId ?? ''"
                    :options="options"
                    :aria-label="t('settings.mossydew.project')"
                    class="control--medium"
                    @update:model-value="choose"
                />
            </FormField>
            <p class="mossydew-settings__status">
                {{ link.syncedAt ? t('settings.mossydew.syncedAt', { date: formatDateTime(link.syncedAt) }) : t('settings.mossydew.neverSynced') }}
            </p>
            <p v-if="link.error" class="mossydew-settings__status">
                <StatusBadge tone="danger">{{ t('settings.mossydew.failed') }}</StatusBadge>
                {{ t(`settings.mossydew.errors.${link.error}`) }}
            </p>
            <div class="mossydew-settings__actions">
                <ConfirmButton
                    variant="secondary"
                    :label="t('settings.mossydew.disconnect')"
                    :title="t('settings.mossydew.disconnectTitle')"
                    :message="t('settings.mossydew.disconnectMessage')"
                    :confirm-label="t('settings.mossydew.disconnect')"
                    @confirm="disconnect"
                />
            </div>
        </div>
    </BaseCard>
</template>

<style scoped>
.mossydew-settings { display: flex; flex-direction: column; gap: var(--space-4); }
.mossydew-settings__intro { margin: 0 0 var(--space-4); color: var(--color-muted); font-size: var(--font-size-md); }
.mossydew-settings__status { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--font-size-md); }
.mossydew-settings__actions { display: flex; justify-content: flex-end; }
</style>
