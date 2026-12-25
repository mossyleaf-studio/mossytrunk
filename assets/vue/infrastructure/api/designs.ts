import type { Ref } from 'vue';
import type { CollectionPayload, Design, DesignBoard, DesignPayload, RenditionPayload, Validation } from '../../domain/design.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/designs';
const collections = '/api/design-collections';

export const loadDesignBoard = (target: Ref<DesignBoard | null>, failure: Ref<Error | null>) => api.load(url, target, failure);
export const loadDesign = (id: string, target: Ref<Design | null>, failure: Ref<Error | null>) => api.load(`${url}/${id}`, target, failure);
export const createDesign = (payload: DesignPayload) => api.post<{ id: string }>(url, payload);
export const updateDesign = (id: string, payload: DesignPayload) => api.put(`${url}/${id}`, payload);
export const deleteDesign = (id: string) => api.del(`${url}/${id}`);
export const setDesignCurrent = (id: string, current: boolean) => api.put(`${url}/${id}/current`, { current });
export const validateDesign = (id: string) => api.post<Validation>(`${url}/${id}/validation`);
export const declineDesign = (id: string, categoryId: string) => api.post(`${url}/${id}/renditions`, { categoryId });
export const adjustRendition = (id: string, renditionId: string, payload: RenditionPayload) => api.put(`${url}/${id}/renditions/${renditionId}`, payload);
export const withdrawRendition = (id: string, renditionId: string) => api.del(`${url}/${id}/renditions/${renditionId}`);
export const addDesignVariant = (id: string, label: string) => api.post(`${url}/${id}/variants`, { label });
export const renameDesignVariant = (id: string, from: string, to: string) => api.post(`${url}/${id}/variant-renaming`, { from, to });
export const archiveDesignVariant = (id: string, label: string, archived: boolean) => api.put(`${url}/${id}/variant-archiving`, { label, archived });
export const removeDesignVariant = (id: string, label: string) => api.post(`${url}/${id}/variant-removal`, { label });
export const createCollection = (payload: CollectionPayload) => api.post<{ id: string }>(collections, payload);
export const saveCollection = (id: string | null, payload: CollectionPayload) => (id ? api.put(`${collections}/${id}`, payload) : createCollection(payload));
export const deleteCollection = (id: string) => api.del(`${collections}/${id}`);
export const setCollectionCurrent = (id: string, current: boolean) => api.put(`${collections}/${id}/current`, { current });
export const validateCollection = (id: string) => api.post<Validation>(`${collections}/${id}/validation`);
