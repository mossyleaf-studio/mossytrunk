import { ref } from 'vue';
import type { Changelog } from '../domain/changelog.ts';
import { loadChangelog } from '../infrastructure/api/changelog.ts';

export function useChangelog() {
    const changelog = ref<Changelog | null>(null);
    const loadError = ref<Error | null>(null);

    return { changelog, loadError, load: () => loadChangelog(changelog, loadError) };
}
