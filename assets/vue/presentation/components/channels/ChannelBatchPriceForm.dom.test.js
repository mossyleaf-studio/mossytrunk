import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ChannelBatchPriceForm from './ChannelBatchPriceForm.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

vi.mock('../../../composables/useChannelPrices.ts', async (original) => ({
    ...(await original()),
    emptyChannelPriceChange: () => ({ target: 'shop', mode: 'derived', price: null, source: 'stand', adjustment: 20_000, unit: 'percent' }),
}));

const channels = [{ id: 'stand', name: 'Stand', main: true }, { id: 'shop', name: 'Boutique', main: false }];

let host;

afterEach(() => host.remove());

describe('ChannelBatchPriceForm refusal', () => {
    it('says why under the adjustment and keeps what was typed', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const submit = async () => { throw Object.assign(new Error('refused'), { fieldErrors: { 'channelPrice.adjustment': 'Hors limites' } }); };
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(TooltipProvider, null, () => h(ChannelBatchPriceForm, { channel: channels[1], channels, products: [], submit })) }).use(i18n).mount(host);
        await nextTick();

        host.querySelector('form').dispatchEvent(new Event('submit', { cancelable: true }));
        await new Promise((resolve) => setTimeout(resolve));

        const field = host.querySelector('.batch-channel-price__adjustment');
        expect(field.closest('.form-field, .form-section').textContent).toContain('Hors limites');
        expect(field.querySelector('input').value.replace(/\D/g, '')).toBe('20000');
    });
});
