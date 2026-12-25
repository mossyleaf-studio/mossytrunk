<script setup lang="ts">
import { onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BackLink from '../components/ui/BackLink.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import FormDisclosure from '../components/ui/FormDisclosure.vue';
import { formatDate } from '../../i18n/useDate.ts';
import { isUserSection, pullRequestUrl } from '../../domain/changelog.ts';
import { useChangelog } from '../../application/useChangelog.ts';

const { t } = useI18n();
const { changelog, loadError, load } = useChangelog();

onMounted(load);
</script>

<template>
    <AppLayout :title="t('changelog.title')" :failure="loadError" @retry="load">
        <template #back><BackLink href="/settings">{{ t('changelog.back') }}</BackLink></template>
        <template #meta>{{ t('changelog.intro') }}</template>
        <div class="changelog-page">
            <BaseCard v-if="changelog && !changelog.available">
                <p class="changelog-page__note" role="status">{{ t('changelog.unavailable') }}</p>
            </BaseCard>
            <BaseCard v-else-if="changelog && changelog.releases.length === 0">
                <p class="changelog-page__note">{{ t('changelog.empty') }}</p>
            </BaseCard>
            <BaseCard v-for="(release, index) in changelog?.releases ?? []" :key="release.tag">
                <FormDisclosure :title="release.tag" :summary="formatDate(release.publishedAt)" keep-summary :open="index === 0">
                    <FormDisclosure v-for="section in release.sections" :key="section.title" :title="section.title || release.tag" :summary="String(section.items.length)" :open="isUserSection(section)">
                        <ul class="changelog-page__items">
                            <li v-for="(item, position) in section.items" :key="position">
                                <strong v-if="item.scope">{{ item.scope }}:</strong>
                                {{ item.subject }}
                                <a
                                    v-if="item.pullRequest"
                                    class="changelog-page__pull-request"
                                    :href="pullRequestUrl(item.pullRequest)"
                                    :aria-label="t('changelog.pullRequest', { number: item.pullRequest })"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >#{{ item.pullRequest }}</a>
                            </li>
                        </ul>
                    </FormDisclosure>
                </FormDisclosure>
            </BaseCard>
        </div>
    </AppLayout>
</template>

<style scoped>
.changelog-page { display: flex; flex-direction: column; gap: var(--space-4); }
.changelog-page__note { margin: 0; color: var(--color-muted); }
.changelog-page__items { display: flex; flex-direction: column; gap: var(--space-2); margin: 0; padding-left: var(--space-5); font-size: var(--font-size-md); }
.changelog-page__pull-request { color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
