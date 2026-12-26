import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ChannelBatchPriceForm from './ChannelBatchPriceForm.vue';
import { field, find, found } from '../../domHarness.ts';
import { aChannel } from '../../recordsHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

vi.mock('../../../domain/useChannelPrices.ts', async (original) => ({
    ...(await original()),
    emptyChannelPriceChange: () => ({ target: 'shop', mode: 'derived', price: null, source: 'stand', adjustment: 20_000, unit: 'percent' }),
}));

const shop = aChannel({ id: 'shop', name: 'Boutique' });
const channels = [aChannel({ main: true }), shop];

let host: HTMLElement;

afterEach(() => host.remove());

describe('ChannelBatchPriceForm refusal', () => {
    it('says why under the adjustment and keeps what was typed', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const submit = async () => { throw Object.assign(new Error('refused'), { fieldErrors: { 'channelPrice.adjustment': 'Hors limites' } }); };
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(TooltipProvider, null, () => h(ChannelBatchPriceForm, { channel: shop, channels, products: [], submit })) }).use(i18n).mount(host);
        await nextTick();

        find('form', host).dispatchEvent(new Event('submit', { cancelable: true }));
        await new Promise((resolve) => setTimeout(resolve));

        const adjustment = find('.batch-channel-price__adjustment', host);
        expect(found(adjustment.closest('.form-field, .form-section'), HTMLElement).textContent).toContain('Hors limites');
        expect(field('input', adjustment).value.replace(/\D/g, '')).toBe('20000');
    });
});
