import type { Ref } from 'vue';
import type { DiscountRule, DiscountRulePayload } from '../../domain/discountRule.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/discount-rules';

export const loadDiscountRules = (target: Ref<DiscountRule[]>, failure: Ref<Error | null>) => api.load(url, target, failure);
export const createDiscountRule = (payload: DiscountRulePayload) => api.post(url, payload);
export const updateDiscountRule = (id: string, payload: DiscountRulePayload) => api.put(`${url}/${id}`, payload);
export const setDiscountRuleActive = (id: string, active: boolean) => (active
    ? api.put(`${url}/${id}/activation`)
    : api.del(`${url}/${id}/activation`));
export const deleteDiscountRule = (id: string) => api.del(`${url}/${id}`);
