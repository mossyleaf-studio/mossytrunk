<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import AppearanceSettings from '../components/settings/AppearanceSettings.vue';
import ConnectedServicesSettings from '../components/settings/ConnectedServicesSettings.vue';
import ReferenceFormats from '../components/settings/ReferenceFormats.vue';
import ReferenceFormatForm from '../components/settings/ReferenceFormatForm.vue';
import PlanningSettingsForm from '../components/settings/PlanningSettingsForm.vue';
import MossyDewSettings from '../components/settings/MossyDewSettings.vue';
import ContributionRatesForm from '../components/settings/ContributionRatesForm.vue';
import SettingsSections from '../components/settings/SettingsSections.vue';
import DocumentSettingsForm from '../components/settings/DocumentSettingsForm.vue';
import DocumentTemplates from '../components/settings/DocumentTemplates.vue';
import DisplaySettings from '../components/settings/DisplaySettings.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import type { ReferenceFormat } from '../../domain/referenceFormat.ts';
import { firstError } from '../../application/loadErrors.ts';
import { useSaved } from '../../application/useSaved.ts';
import { useSignedInUser } from '../../application/useSignedInUser.ts';
import { useReferenceFormats } from '../../application/useReferenceFormats.ts';
import { usePlanningSettings } from '../../application/usePlanningSettings.ts';
import { useContributionRates } from '../../application/useContributionRates.ts';
import { useDocumentSettings } from '../../application/useDocumentSettings.ts';

const { t } = useI18n();

const session = useSignedInUser();
const references = useReferenceFormats();
const done = useSaved({ reload: () => references.load() });
const planningSaved = useSaved();
const planningSettings = usePlanningSettings();
const contributions = useContributionRates();
const contributionsSaved = useSaved();
const documents = useDocumentSettings();
const documentsSaved = useSaved({ reload: () => documents.load() });
const failure = firstError(references.loadError, planningSettings.loadError, contributions.loadError, documents.loadError);

const editingFormat = ref<ReferenceFormat>();
const formatModalOpen = ref(false);
const formatKind = computed(() => (editingFormat.value ? t(`settings.references.kinds.${editingFormat.value.kind}`) : ''));

function openFormat(format: ReferenceFormat) {
    editingFormat.value = format;
    formatModalOpen.value = true;
}

async function onFormatSaved(renamed: number) {
    formatModalOpen.value = false;
    await done(renamed > 0
        ? t('settings.references.renamed', { kind: formatKind.value, count: renamed }, renamed)
        : t('settings.references.saved', { kind: formatKind.value }));
}

const reload = () => Promise.all([references.load(), planningSettings.load(), contributions.load(), documents.load()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="t('settings.title')" :failure="failure" @retry="reload">
        <template v-if="session?.workspace" #meta>{{ session.workspace }}</template>
        <template v-if="session?.accountsUrl" #actions>
            <BaseButton :href="session.accountsUrl" variant="secondary">{{ t('settings.manageAccount') }}</BaseButton>
        </template>
        <div class="settings-page">
            <SettingsSections />
            <div class="settings-page__sections">
                <div id="services" class="settings-page__section" tabindex="-1">
                    <ConnectedServicesSettings />
                </div>
                <div id="references" class="settings-page__section" tabindex="-1">
                    <BaseCard v-if="!references.loadError.value" :title="t('settings.references.title')">
                        <p class="settings-page__intro">{{ t('settings.references.intro') }}</p>
                        <ReferenceFormats :formats="references.formats.value" @edit="openFormat" />
                    </BaseCard>
                </div>
                <div id="planning" class="settings-page__section" tabindex="-1">
                    <BaseCard :title="t('settings.planning.title')">
                        <PlanningSettingsForm
                            v-if="planningSettings.settings.value"
                            :settings="planningSettings.settings.value"
                            :submit="planningSettings.define"
                            @saved="planningSaved(t('settings.planning.saved'))"
                        />
                    </BaseCard>
                </div>
                <div id="mossydew" class="settings-page__section" tabindex="-1">
                    <MossyDewSettings />
                </div>
                <div id="contributions" class="settings-page__section" tabindex="-1">
                    <BaseCard :title="t('settings.contributions.title')">
                        <ContributionRatesForm
                            v-if="contributions.rates.value"
                            :years="contributions.rates.value.years"
                            :submit="contributions.define"
                            @saved="contributionsSaved(t('settings.contributions.saved'))"
                        />
                    </BaseCard>
                </div>
                <div id="documents" class="settings-page__section" tabindex="-1">
                    <BaseCard :title="t('settings.documents.title')">
                        <template v-if="documents.settings.value">
                            <DocumentTemplates
                                :templates="documents.settings.value.templates"
                                :upload="documents.upload"
                                :preview="documents.preview"
                                :reload="documents.load"
                            />
                            <DocumentSettingsForm
                                class="settings-page__seller"
                                :settings="documents.settings.value"
                                :submit="documents.define"
                                @saved="documentsSaved(t('settings.documents.saved'))"
                            />
                        </template>
                    </BaseCard>
                </div>
                <div id="appearance" class="settings-page__section" tabindex="-1">
                    <BaseCard :title="t('settings.appearance.title')">
                        <p class="settings-page__intro">{{ t('settings.appearance.intro') }}</p>
                        <AppearanceSettings />
                    </BaseCard>
                </div>
                <div id="display" class="settings-page__section" tabindex="-1">
                    <BaseCard :title="t('settings.display.title')">
                        <DisplaySettings />
                    </BaseCard>
                </div>
            </div>
        </div>
        <BaseModal v-model:open="formatModalOpen" :title="t('settings.references.edit', { kind: formatKind })">
            <ReferenceFormatForm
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
.settings-page { display: grid; grid-template-columns: 12rem minmax(0, 1fr); gap: var(--space-6); }
.settings-page__sections { display: flex; flex-direction: column; gap: var(--space-4); }
.settings-page__section { scroll-margin-top: var(--space-4); }
.settings-page__seller { margin-top: var(--space-5); padding-top: var(--space-5); border-top: 0.0625rem solid var(--color-border); }
.settings-page__intro { margin: 0 0 var(--space-4); color: var(--color-muted); font-size: var(--font-size-md); }

@media (max-width: 40rem) {
    .settings-page { grid-template-columns: minmax(0, 1fr); }
}
</style>
