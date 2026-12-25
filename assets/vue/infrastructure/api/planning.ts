import type { Ref } from 'vue';
import type { CommissionWork, CommissionWorkPayload, CommissionWorkPreview } from '../../domain/commissionWork.ts';
import type { ReplanChoice, ReplanPreview } from '../../domain/lateWork.ts';
import type { DesignRelease, EventPreparation, Planning, PlanningSettings, ReleaseOwner, ReleasePayload, RestockPayload } from '../../domain/planning.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const settingsUrl = '/api/planning-settings';
const releasesUrl = '/api/releases';
const lateReleasesUrl = '/api/late-releases';
const restocksUrl = '/api/restocks';
const workUrl = (commissionId: string) => `/api/commissions/${commissionId}/work`;

export const loadPlanning = (target: Ref<Planning | null>, failure: Ref<Error | null>) => api.load('/api/planning', target, failure);

export const loadPlanningSettings = (target: Ref<PlanningSettings | null>, failure: Ref<Error | null>) => api.load(settingsUrl, target, failure);
export const definePlanningSettings = (payload: PlanningSettings) => api.put(settingsUrl, payload);

export const loadEventPreparation = (eventId: string, target: Ref<EventPreparation | null>, failure: Ref<Error | null>) => api.load(`/api/events/${eventId}/preparation`, target, failure);

export const loadDesignRelease = (designId: string, target: Ref<DesignRelease | null>, failure: Ref<Error | null>) => api.load(`/api/designs/${designId}/release`, target, failure);
export const planRelease = (owner: Pick<ReleaseOwner, 'kind' | 'id'>, payload: ReleasePayload) => api.post(`/api/${owner.kind === 'collection' ? 'design-collections' : 'designs'}/${owner.id}/release`, payload);
export const replanRelease = (id: string, payload: ReleasePayload) => api.put(`${releasesUrl}/${id}`, payload);
export const cancelRelease = (id: string) => api.del(`${releasesUrl}/${id}`);
export const tickReleaseStep = (id: string, step: string, done: boolean) => api.put(`${releasesUrl}/${id}/steps`, { step, done });

export const previewLateReleases = (releases: ReplanChoice[]) => api.query<ReplanPreview>(`${lateReleasesUrl}/preview`, { releases });
export const replanLateReleases = (releases: ReplanChoice[]) => api.post(lateReleasesUrl, { releases });

export const saveRestock = (id: string | null | undefined, payload: RestockPayload) => (id
    ? api.put(`${restocksUrl}/${id}`, payload)
    : api.post(restocksUrl, payload));
export const cancelRestock = (id: string) => api.del(`${restocksUrl}/${id}`);
export const tickRestock = (id: string, ordered: boolean) => api.put(`${restocksUrl}/${id}/ordered`, { ordered });

export const loadCommissionWork = (commissionId: string, target: Ref<CommissionWork | null>, failure: Ref<Error | null>) => api.load(workUrl(commissionId), target, failure);
export const previewCommissionWork = (commissionId: string, payload: CommissionWorkPayload) => api.query<CommissionWorkPreview>(`${workUrl(commissionId)}/preview`, payload);
export const saveCommissionWork = (commissionId: string, payload: CommissionWorkPayload) => api.put(workUrl(commissionId), payload);
export const tickCommissionWork = (commissionId: string, done: boolean) => api.put(`${workUrl(commissionId)}/done`, { done });
export const removeCommissionWork = (commissionId: string) => api.del(workUrl(commissionId));
