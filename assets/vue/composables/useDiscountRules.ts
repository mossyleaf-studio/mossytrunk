import { computed, ref } from 'vue';
import type { DiscountRule } from '../domain/discountRule.ts';
import { useApi } from '../infrastructure/useApi.ts';

type Payload = Record<string, unknown>;

export const manualRulesOn = (rules: DiscountRule[], day: string): DiscountRule[] => rules.filter((rule) => rule.manual
    && (!rule.startsOn || rule.startsOn <= day)
    && (!rule.endsOn || day <= rule.endsOn));

export function useDiscountRules() {
    const api = useApi();
    const rules = ref<DiscountRule[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load('/api/discount-rules', rules, loadError);
    }

    const create = (payload: Payload) => api.post('/api/discount-rules', payload);
    const update = (id: string, payload: Payload) => api.put(`/api/discount-rules/${id}`, payload);
    const setActive = (id: string, active: boolean) => (active
        ? api.put(`/api/discount-rules/${id}/activation`)
        : api.del(`/api/discount-rules/${id}/activation`));
    const remove = (id: string) => api.del(`/api/discount-rules/${id}`);

    const currentRules = computed(() => rules.value.filter((rule) => rule.status !== 'expired'));
    const pastRules = computed(() => rules.value
        .filter((rule) => rule.status === 'expired')
        .sort((a, b) => (b.endsOn ?? '').localeCompare(a.endsOn ?? '')));

    return { rules, loadError, currentRules, pastRules, load, create, update, setActive, remove };
}
