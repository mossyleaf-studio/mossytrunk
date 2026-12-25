import type { Ref } from 'vue';
import type { MossyDewLink, MossyDewProject } from '../../domain/mossyDew.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/mossydew';

export const loadMossyDewLink = (target: Ref<MossyDewLink | null>, failure: Ref<Error | null>) => api.load(url, target, failure);
export const queryMossyDewProjects = () => api.query<MossyDewProject[]>(`${url}/projects`);
export const connectMossyDew = (token: string) => api.put(`${url}/token`, { token });
export const chooseMossyDewProject = (projectId: string) => api.put(`${url}/project`, { projectId });
export const disconnectMossyDew = () => api.del(url);
