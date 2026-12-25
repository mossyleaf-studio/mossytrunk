import type { Ref } from 'vue';
import type { Changelog } from '../../domain/changelog.ts';
import { useApi } from '../useApi.ts';

const api = useApi();

export const loadChangelog = (target: Ref<Changelog | null>, failure: Ref<Error | null>) => api.load<Changelog | null>('/api/changelog', target, failure);
