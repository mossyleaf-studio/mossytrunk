import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import StockCheckPage from './StockCheckPage.vue';
import { useToast } from '../../application/useToast.ts';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

vi.mock('../layouts/AppLayout.vue', () => ({
    default: { setup: (_, { slots }) => () => h('div', [slots.actions?.(), slots.default?.()]) },
}));

vi.mock('../../application/useEvent.ts', () => ({
    useEvent: () => ({ event: { value: null }, loadError: { value: null }, load: async () => {} }),
}));

const api = vi.hoisted(() => ({ dismissDiscrepancy: null, loadStockSheet: null, loadStockChecks: async () => {}, takeStockCheck: null }));
vi.mock('../../infrastructure/api/stock.ts', () => api);
vi.mock('../../infrastructure/useSession.ts', () => ({ useSession: () => ({ workspace: 'Atelier' }) }));

const stored = new Map();
vi.stubGlobal('localStorage', { getItem: (key) => stored.get(key) ?? null, setItem: (key, value) => stored.set(key, value), removeItem: (key) => stored.delete(key) });

const lines = (soldAtEvent = 0) => ['Sticker', 'Print'].map((label) => ({ productId: label, variant: null, label, onHand: 5, soldAtEvent, supply: false }));

beforeEach(() => {
    stored.clear();
    api.loadStockSheet = async (eventId, sheet) => {
        sheet.value = lines();
    };
    api.takeStockCheck = async () => {
        throw Object.assign(new Error('refused'), { status: 422, fieldErrors: { 'items[0].counted': 'Trop grand.' } });
    };
});

let host;

afterEach(() => {
    host.remove();
});

const settle = () => new Promise((resolve) => setTimeout(resolve));

async function opened() {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(StockCheckPage, { eventId: 'e1' })) }).use(i18n).mount(host);
    await settle();
}

const rows = () => [...host.querySelectorAll('tbody tr')];
const soldOnly = () => host.querySelector('[role="switch"]');

async function type(input, value) {
    input.focus();
    input.value = value;
    input.dispatchEvent(new Event('input'));
    input.blur();
    await nextTick();
}

describe('StockCheckPage refusal', () => {
    it('says why on the refused line, names it in the toast and keeps the count', async () => {
        await opened();
        const input = rows()[1].querySelector('input');
        await type(input, '2000000');

        [...host.querySelectorAll('button')].find((button) => button.textContent.trim() === 'stock.check.save').click();
        await settle();

        expect(rows().map((row) => row.querySelector('[role="alert"]')?.textContent ?? null)).toEqual([null, 'Trop grand.']);
        expect(useToast().toasts.map((toast) => toast.message)).toEqual(['stock.check.refusedLine']);
        expect(input.value.replace(/\D/g, '')).toBe('2000000');
    });
});

describe('StockCheckPage loading from memory then from the server', () => {
    it('keeps the count typed and the switch moved meanwhile, and brings the rest of the draft back', async () => {
        stored.set('Atelier:mossytrunk.stock-count-draft.e1', JSON.stringify({ version: 1, savedAt: Date.now(), counts: { 'Sticker|': 2, 'Print|': 3 } }));
        let answer;
        api.loadStockSheet = (eventId, sheet) => {
            sheet.value = lines(1);
            return new Promise((resolve) => {
                answer = () => {
                    sheet.value = lines(1);
                    resolve();
                };
            });
        };
        await opened();
        soldOnly().click();
        await type(rows()[0].querySelector('input'), '7');
        await new Promise((resolve) => setTimeout(resolve, 400));

        answer();
        await settle();

        expect(rows().map((row) => row.querySelector('input').value)).toEqual(['7', '3']);
        expect(soldOnly().getAttribute('aria-checked')).toBe('false');
    });
});
