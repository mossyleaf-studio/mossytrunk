import { createApp, h, nextTick, type Ref, type Slots } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import StockCheckPage from './StockCheckPage.vue';
import { useToast } from '../../application/useToast.ts';
import { field, find, findAll, withText } from '../domHarness.ts';
import type { StockSheetLine } from '../../domain/stock.ts';
import { present } from '../../domain/present.ts';

vi.mock('../../i18n/index.ts', () => ({ t: (key: string) => key }));

vi.mock('../layouts/AppLayout.vue', () => ({
    default: { setup: (_: unknown, { slots }: { slots: Slots }) => () => h('div', [slots['actions']?.(), slots['default']?.()]) },
}));

vi.mock('../../application/useEvent.ts', () => ({
    useEvent: () => ({ event: { value: null }, loadError: { value: null }, load: async () => {} }),
}));

interface StockApi {
    dismissDiscrepancy: () => Promise<unknown>;
    loadStockSheet: (eventId: string, sheet: Ref<StockSheetLine[]>) => Promise<unknown>;
    loadStockChecks: () => Promise<unknown>;
    takeStockCheck: () => Promise<unknown>;
}

const api = vi.hoisted((): StockApi => {
    const unexpected = () => Promise.reject(new Error('unexpected call'));
    return { dismissDiscrepancy: unexpected, loadStockSheet: unexpected, loadStockChecks: async () => {}, takeStockCheck: unexpected };
});
vi.mock('../../infrastructure/api/stock.ts', () => api);
vi.mock('../../infrastructure/useSession.ts', () => ({ useSession: () => ({ workspace: 'Atelier' }) }));

const stored = new Map<string, string>();
vi.stubGlobal('localStorage', { getItem: (key: string) => stored.get(key) ?? null, setItem: (key: string, value: string) => stored.set(key, value), removeItem: (key: string) => stored.delete(key) });

const lines = (soldAtEvent = 0) => ['Sticker', 'Print'].map((label) => ({ productId: label, variant: null, label, categoryName: null, onHand: 5, soldAtEvent, supply: false }));

beforeEach(() => {
    stored.clear();
    api.loadStockSheet = async (_eventId, sheet) => {
        sheet.value = lines();
    };
    api.takeStockCheck = async () => {
        throw Object.assign(new Error('refused'), { status: 422, fieldErrors: { 'items[0].counted': 'Trop grand.' } });
    };
});

let host: HTMLElement;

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

const rows = () => findAll('tbody tr', host);
const soldOnly = () => find('[role="switch"]', host);

async function type(input: HTMLInputElement | HTMLTextAreaElement, value: string) {
    input.focus();
    input.value = value;
    input.dispatchEvent(new Event('input'));
    input.blur();
    await nextTick();
}

describe('StockCheckPage refusal', () => {
    it('says why on the refused line, names it in the toast and keeps the count', async () => {
        await opened();
        const input = field('input', present(rows()[1]));
        await type(input, '2000000');

        withText(host.querySelectorAll('button'), 'stock.check.save').click();
        await settle();

        expect(rows().map((row) => row.querySelector('[role="alert"]')?.textContent ?? null)).toEqual([null, 'Trop grand.']);
        expect(useToast().toasts.map((toast) => toast.message)).toEqual(['stock.check.refusedLine']);
        expect(input.value.replace(/\D/g, '')).toBe('2000000');
    });
});

describe('StockCheckPage loading from memory then from the server', () => {
    it('keeps the count typed and the switch moved meanwhile, and brings the rest of the draft back', async () => {
        stored.set('Atelier:mossytrunk.stock-count-draft.e1', JSON.stringify({ version: 1, savedAt: Date.now(), counts: { 'Sticker|': 2, 'Print|': 3 } }));
        let answer: (() => void) | undefined;
        api.loadStockSheet = (_eventId, sheet) => {
            sheet.value = lines(1);
            return new Promise<void>((resolve) => {
                answer = () => {
                    sheet.value = lines(1);
                    resolve();
                };
            });
        };
        await opened();
        soldOnly().click();
        await type(field('input', present(rows()[0])), '7');
        await new Promise((resolve) => setTimeout(resolve, 400));

        present(answer)();
        await settle();

        expect(rows().map((row) => field('input', row).value)).toEqual(['7', '3']);
        expect(soldOnly().getAttribute('aria-checked')).toBe('false');
    });
});
