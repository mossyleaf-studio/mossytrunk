<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import AppearanceSettings from '../components/settings/AppearanceSettings.vue';
import ConnectedServicesSettings from '../components/settings/ConnectedServicesSettings.vue';
import ReferenceFormats from '../components/settings/ReferenceFormats.vue';
import ReferenceFormatForm from '../components/settings/ReferenceFormatForm.vue';
import PlanningSettingsForm from '../components/settings/PlanningSettingsForm.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import { firstError } from '../composables/loadErrors.ts';
import { useSaved } from '../composables/useSaved.js';
import { useSession } from '../composables/useSession.js';
import { useReferenceFormats } from '../composables/useReferenceFormats.js';
import { usePlanningSettings } from '../composables/usePlanningSettings.js';

const dirty = reactive({});

const { t } = useI18n();

const session = useSession();
const references = useReferenceFormats();
const done = useSaved({ reload: () => references.load() });
const planningSaved = useSaved();
const planningSettings = usePlanningSettings();
const failure = firstError(references.loadError, planningSettings.loadError);

const editingFormat = ref(null);
const formatModalOpen = ref(false);
const formatKind = computed(() => (editingFormat.value ? t(`settings.references.kinds.${editingFormat.value.kind}`) : ''));

function openFormat(format) {
    editingFormat.value = format;
    formatModalOpen.value = true;
}

async function onFormatSaved(renamed) {
    formatModalOpen.value = false;
    await done(renamed > 0
        ? t('settings.references.renamed', { kind: formatKind.value, count: renamed }, renamed)
        : t('settings.references.saved', { kind: formatKind.value }));
}

const reload = () => Promise.all([references.load(), planningSettings.load()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="t('settings.title')" :failure="failure" @retry="reload">
        <div class="settings-page">
            <div class="settings-page__account">
                <p class="settings-page__workspace">{{ t('settings.workspace') }} <strong>{{ session.workspace }}</strong></p>
                <BaseButton v-if="session.accountsUrl" :href="session.accountsUrl" variant="secondary">{{ t('settings.manageAccount') }}</BaseButton>
            </div>
            <ConnectedServicesSettings />
            <BaseCard v-if="!references.loadError.value" :title="t('settings.references.title')">
                <p class="settings-page__intro">{{ t('settings.references.intro') }}</p>
                <ReferenceFormats :formats="references.formats.value" @edit="openFormat" />
            </BaseCard>
            <BaseCard :title="t('settings.planning.title')">
                <p class="settings-page__intro">{{ t('settings.planning.intro') }}</p>
                <PlanningSettingsForm
                    v-if="planningSettings.settings.value"
                    :settings="planningSettings.settings.value"
                    :submit="planningSettings.define"
                    @saved="planningSaved(t('settings.planning.saved'))"
                />
            </BaseCard>
            <BaseCard :title="t('settings.appearance.title')">
                <p class="settings-page__intro">{{ t('settings.appearance.intro') }}</p>
                <AppearanceSettings />
            </BaseCard>
            <p class="settings-page__changelog"><a href="/settings/changelog">{{ t('settings.changelog') }}</a></p>
        </div>
        <BaseModal v-model:open="formatModalOpen" :dirty="dirty.formatModalOpen" :title="t('settings.references.edit', { kind: formatKind })">
            <ReferenceFormatForm
                v-model:dirty="dirty.formatModalOpen"
                v-if="editingFormat"
                :key="editingFormat.kind"
                :format="editingFormat"
                :preview="references.preview"
                :change="references.change"
                @saved="onFormatSaved"
                @cancel="formatModalOpen = false"
            />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.settings-page { display: flex; flex-direction: column; gap: var(--space-4); }
.settings-page__account { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); }
.settings-page__workspace { margin: 0; color: var(--color-muted); }
.settings-page__changelog { margin: 0; font-size: var(--font-size-sm); text-align: right; }
.settings-page__intro { margin: 0 0 var(--space-4); color: var(--color-muted); font-size: var(--font-size-md); }
</style>
