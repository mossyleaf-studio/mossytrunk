import { computed, ref } from 'vue';
import type { DiscountRule } from '../domain/discountRule.ts';
import { currentRulesOf, pastRulesOf } from '../domain/discountRule.ts';
import { createDiscountRule, deleteDiscountRule, loadDiscountRules, setDiscountRuleActive, updateDiscountRule } from '../infrastructure/api/discountRules.ts';

export function useDiscountRules() {
    const rules = ref<DiscountRule[]>([]);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadDiscountRules(rules, loadError);
    };
    const currentRules = computed(() => currentRulesOf(rules.value));
    const pastRules = computed(() => pastRulesOf(rules.value));

    return { rules, loadError, currentRules, pastRules, load, create: createDiscountRule, update: updateDiscountRule, setActive: setDiscountRuleActive, remove: deleteDiscountRule };
}
