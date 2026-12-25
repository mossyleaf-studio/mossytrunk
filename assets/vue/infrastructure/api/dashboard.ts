import type { Ref } from 'vue';
import type { Dashboard } from '../../domain/dashboard.ts';
import { useApi } from '../useApi.ts';

const api = useApi();

export const loadDashboard = (year: number | null, target: Ref<Dashboard | null>, failure: Ref<Error | null>) => api.load(`/api/dashboard${year ? `?year=${year}` : ''}`, target, failure);
