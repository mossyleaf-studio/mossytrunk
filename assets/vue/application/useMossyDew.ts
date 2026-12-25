import { ref } from 'vue';
import type { MossyDewLink, MossyDewProject } from '../domain/mossyDew.ts';
import { chooseMossyDewProject, connectMossyDew, disconnectMossyDew, loadMossyDewLink, queryMossyDewProjects } from '../infrastructure/api/mossyDew.ts';
import { useDebouncedQuery } from './useDebouncedQuery.ts';

export function useMossyDew() {
    const link = ref<MossyDewLink | null>(null);
    const loadError = ref<Error | null>(null);
    const { result: projects, error: projectsError, refresh: loadProjects } = useDebouncedQuery<MossyDewProject[]>(
        () => link.value?.linked,
        () => (link.value?.linked ? queryMossyDewProjects() : null),
        { delay: 0 },
    );

    return {
        link,
        projects,
        loadError,
        projectsError,
        loadProjects,
        load: () => loadMossyDewLink(link, loadError),
        connect: connectMossyDew,
        choose: chooseMossyDewProject,
        disconnect: disconnectMossyDew,
    };
}
