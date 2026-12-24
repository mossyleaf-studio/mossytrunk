<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { useMossyDew } from '../../../composables/useMossyDew.ts';
import { useFormDirty } from '../../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../../composables/useFormSubmit.ts';
import { useMutation } from '../../../composables/useMutation.ts';
import { formatDateTime } from '../../../composables/useDate.ts';

const { t } = useI18n();
const mossyDew = useMossyDew();
const { link, projects, loadError, projectsError } = mossyDew;
const { run, busy } = useMutation({ reload: () => mossyDew.load() });
const token = ref('');
const { saving, errors, run: submit } = useFormSubmit();
useFormDirty(ref(false), () => token.value);
const options = computed(() => projects.value === null
    ? [{ value: link.value?.projectId ?? '', label: t('settings.mossydew.loadingProjects') }]
    : projects.value.map((project) => ({ value: project.id, label: project.name })));

async function connect() {
    if (!(await submit(() => mossyDew.connect(token.value)))) return;
    token.value = '';
    await run(() => Promise.resolve(), t('settings.mossydew.linked'));
}

const choose = (projectId: string | number) => run(() => mossyDew.choose(String(projectId)), t('settings.mossydew.projectChosen'));
const disconnect = () => run(() => mossyDew.disconnect(), t('settings.mossydew.disconnected'));

onMounted(() => mossyDew.load());
</script>

<template>
    <BaseCard :title="t('settings.mossydew.title')">
        <p class="mossydew-settings__intro">{{ t('settings.mossydew.intro') }}</p>
        <LoadFailure v-if="loadError" :error="loadError" @retry="mossyDew.load" />
        <form v-else-if="link && !link.linked" class="mossydew-settings" novalidate @submit.prevent="connect">
            <fieldset class="form-lock" :disabled="saving">
                <FormErrors :errors="errors" />
                <FormField :label="t('settings.mossydew.token')" :hint="t('settings.mossydew.tokenHint')" :error="errors.token">
                    <input v-model="token" type="password" autocomplete="off">
                </FormField>
                <div class="mossydew-settings__actions">
                    <BaseButton type="submit" :loading="saving">{{ t('settings.mossydew.connect') }}</BaseButton>
                </div>
            </fieldset>
        </form>
        <div v-else-if="link" class="mossydew-settings">
            <LoadFailure v-if="projectsError" :error="projectsError" @retry="mossyDew.loadProjects" />
            <div v-else-if="projects?.length === 0" class="mossydew-settings__status">
                <span>{{ t('settings.mossydew.noProject') }}</span>
                <BaseButton variant="secondary" :loading="busy" @click="run(mossyDew.loadProjects)">{{ t('common.retry') }}</BaseButton>
            </div>
            <FormField v-else as="group" :label="t('settings.mossydew.project')" :hint="t('settings.mossydew.projectHint')">
                <BaseSelect
                    :key="String(projects === null)"
                    :model-value="link.projectId ?? ''"
                    :options="options"
                    :aria-label="t('settings.mossydew.project')"
                    :disabled="projects === null"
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
