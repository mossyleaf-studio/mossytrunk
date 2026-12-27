import { computed, reactive } from 'vue';
import type { DiscountRule } from '../domain/discountRule.ts';
import type { ProductChoice } from '../domain/product.ts';
import { actionOf, emptyForm, fromRule } from '../domain/discountRuleForm.ts';
import { pricingDay, regularPrice, savingOn } from '../domain/rulePrice.ts';

export function useDiscountRuleForm(rule: DiscountRule | null | undefined, products: () => ProductChoice[]) {
    const form = reactive(rule ? fromRule(rule) : emptyForm());
    const action = computed(() => actionOf(form));

    const pricing = computed(() => {
        if (form.manual) {
            return null;
        }
        const day = pricingDay(form.startsOn, form.endsOn);
        const regular = regularPrice(products(), form.conditions, day);
        if (!regular) {
            return null;
        }
        return {
            day,
            regular,
            saving: {
                min: savingOn(regular.min, action.value),
                max: savingOn(regular.max, action.value),
            },
        };
    });

    return { form, action, pricing, reset: () => Object.assign(form, emptyForm()) };
}
