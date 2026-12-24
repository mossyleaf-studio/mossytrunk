import { ref } from 'vue';
import { useApi } from '../infrastructure/useApi.ts';

export interface ReleaseItem {
    scope: string | null;
    subject: string;
    pullRequest: number | null;
}

export interface ReleaseSection {
    title: string;
    items: ReleaseItem[];
}

export interface Release {
    tag: string;
    publishedAt: string;
    sections: ReleaseSection[];
}

export interface Changelog {
    available: boolean;
    releases: Release[];
}

const CHANGELOG_URL = '/api/changelog';
const PULL_REQUEST_URL = 'https://github.com/mossyleaf-studio/mossytrunk/pull';
const USER_SECTIONS = ['Features', 'Bug Fixes', 'Performance Improvements'];

export const pullRequestUrl = (number: number): string => `${PULL_REQUEST_URL}/${number}`;
export const isUserSection = (section: ReleaseSection): boolean => section.title === '' || USER_SECTIONS.includes(section.title);

export function useChangelog() {
    const api = useApi();
    const changelog = ref<Changelog | null>(null);
    const loadError = ref<Error | null>(null);

    return { changelog, loadError, load: () => api.load<Changelog | null>(CHANGELOG_URL, changelog, loadError) };
}
