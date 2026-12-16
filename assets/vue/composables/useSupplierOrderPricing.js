import { computed, ref } from 'vue';
import { prorate, roundHalfAwayFromZero } from './cents.js';
import { landedCosts } from './usePurchasing.js';

export const BY_DISCOUNT = 'discount';
export const BY_PAID = 'paid';

export function useSupplierOrderPricing(form) {
    const adjustBy = ref(BY_DISCOUNT);
    const paid = ref(null);

    const subtotal = computed(() => form.lines.reduce((sum, line) => sum + (line.totalPrice ?? 0), 0));
    const beforeDiscount = computed(() => subtotal.value + (form.deliveryFees ?? 0));
    const paidTooHigh = computed(() => adjustBy.value === BY_PAID && paid.value !== null && paid.value > beforeDiscount.value);
    const discount = computed(() => (adjustBy.value === BY_PAID ? Math.max(0, beforeDiscount.value - (paid.value ?? beforeDiscount.value)) : form.discount ?? 0));
    const total = computed(() => beforeDiscount.value - discount.value);
    const landed = computed(() => landedCosts(form.lines, discount.value, form.deliveryFees));

    const dollars = computed(() => form.currency === 'USD');
    const rate = computed(() => (dollars.value ? form.exchangeRate ?? 0 : 1));
    const inEuros = (cents) => roundHalfAwayFromZero(cents * rate.value);
    const unitCosts = computed(() => form.lines.map((line, index) => (line.quantity > 0 ? inEuros(prorate(landed.value[index], 1, line.quantity)) : 0)));

    return { adjustBy, paid, subtotal, paidTooHigh, discount, total, dollars, inEuros, unitCosts };
}
