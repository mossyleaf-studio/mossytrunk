import { present } from '../domain/present.ts';
import { computed, ref } from 'vue';
import { inEuros as convert, prorate, sumCents, toCents, type Cents } from '../domain/cents.ts';
import { landedCosts } from '../domain/supplierOrderLines.ts';
import { effectivePrices, type GroupedLine, type PriceGroup } from '../domain/supplierOrderGroups.ts';

export const BY_DISCOUNT = 'discount';
export const BY_PAID = 'paid';

interface PricingForm {
    lines: GroupedLine[];
    groups?: PriceGroup[];
    deliveryFees?: number | null | undefined;
    discount?: number | null;
    currency?: string;
    exchangeRate?: number | null | undefined;
}

export function useSupplierOrderPricing(form: PricingForm) {
    const adjustBy = ref(BY_DISCOUNT);
    const paid = ref<Cents | null>(null);

    const prices = computed(() => effectivePrices(form.lines, form.groups ?? []));
    const subtotal = computed(() => sumCents(prices.value.map((price) => price ?? toCents(0))));
    const beforeDiscount = computed(() => subtotal.value + (form.deliveryFees ?? 0));
    const paidTooHigh = computed(() => adjustBy.value === BY_PAID && paid.value !== null && paid.value > beforeDiscount.value);
    const discount = computed(() => (adjustBy.value === BY_PAID ? Math.max(0, beforeDiscount.value - (paid.value ?? beforeDiscount.value)) : form.discount ?? 0));
    const total = computed(() => beforeDiscount.value - discount.value);
    const landed = computed(() => landedCosts(prices.value.map((totalPrice) => ({ totalPrice })), discount.value, form.deliveryFees));

    const dollars = computed(() => form.currency === 'USD');
    const rate = computed(() => (dollars.value ? form.exchangeRate ?? 0 : 1));
    const inEuros = (cents: number) => convert(cents, rate.value);
    const unitCosts = computed(() => form.lines.map(({ quantity }, index) => {
        const units = quantity ?? 0;

        return units > 0 ? inEuros(prorate(present(landed.value[index]), 1, units)) : toCents(0);
    }));

    return { adjustBy, paid, prices, subtotal, paidTooHigh, discount, total, dollars, inEuros, unitCosts };
}
