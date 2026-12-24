import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import StockCheckPage from './StockCheckPage.vue';
import { ApiError } from '../composables/http.ts';
import { useToast } from '../composables/useToast.ts';

vi.mock('../i18n/index.js', () => ({ t: (key) => key }));

vi.mock('../layouts/AppLayout.vue', () => ({
    default: { setup: (_, { slots }) => () => h('div', [slots.actions?.(), slots.default?.()]) },
}));

vi.mock('../composables/useEvents.ts', () => ({
    useEvent: () => ({ event: { value: null }, loadError: { value: null }, load: async () => {} }),
}));

vi.mock('../composables/useStock.ts', () => ({
    useStock: () => ({
        stockSheet: async (eventId, sheet) => {
            sheet.value = ['Sticker', 'Print'].map((label) => ({ productId: label, variant: null, label, onHand: 5, soldAtEvent: 0, supply: false }));
        },
        stockChecks: async () => {},
        takeStockCheck: async () => { throw new ApiError('refused', 422, [{ propertyPath: 'items[0].counted', title: 'Trop grand.' }]); },
    }),
}));

let host;

afterEach(() => {
    host.remove();
    localStorage.clear();
});

const settle = () => new Promise((resolve) => setTimeout(resolve));

describe('StockCheckPage refusal', () => {
    it('says why on the refused line, names it in the toast and keeps the count', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(TooltipProvider, null, () => h(StockCheckPage, { eventId: 'e1' })) }).use(i18n).mount(host);
        await settle();
        const rows = () => [...host.querySelectorAll('tbody tr')];
        const input = rows()[1].querySelector('input');
        input.focus();
        input.value = '2000000';
        input.dispatchEvent(new Event('input'));
        input.blur();
        await nextTick();

        [...host.querySelectorAll('button')].find((button) => button.textContent.trim() === 'stock.check.save').click();
        await settle();

        expect(rows().map((row) => row.querySelector('[role="alert"]')?.textContent ?? null)).toEqual([null, 'Trop grand.']);
        expect(useToast().toasts.map((toast) => toast.message)).toEqual(['stock.check.refusedLine']);
        expect(input.value.replace(/\D/g, '')).toBe('2000000');
    });
});
