import { ref } from 'vue';
import type { MossyDewLink, MossyDewProject } from '../domain/mossyDew.ts';
import { useApi } from '../infrastructure/useApi.ts';
import { useDebouncedQuery } from '../application/useDebouncedQuery.ts';

const LINK_URL = '/api/mossydew';

export function useMossyDew() {
    const api = useApi();
    const link = ref<MossyDewLink | null>(null);
    const loadError = ref<Error | null>(null);
    const { result: projects, error: projectsError, refresh: loadProjects } = useDebouncedQuery<MossyDewProject[]>(
        () => link.value?.linked,
        () => (link.value?.linked ? api.query<MossyDewProject[]>(`${LINK_URL}/projects`) : null),
        { delay: 0 },
    );

    return {
        link,
        projects,
        loadError,
        projectsError,
        loadProjects,
        load: () => api.load(LINK_URL, link, loadError),
        connect: (token: string) => api.put(`${LINK_URL}/token`, { token }),
        choose: (projectId: string) => api.put(`${LINK_URL}/project`, { projectId }),
        disconnect: () => api.del(LINK_URL),
    };
}
