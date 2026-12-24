import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, expect, it, vi } from 'vitest';
import channels from '../../../i18n/fr/channels.json';
import common from '../../../i18n/fr/common.json';
import ui from '../../../i18n/fr/ui.json';
import ChannelCostForm from './ChannelCostForm.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => host.remove());

it('keeps a percentage typed to the hundredth', async () => {
    const submit = vi.fn().mockResolvedValue(undefined);
    host = document.createElement('div');
    document.body.append(host);
    createApp({ render: () => h(ChannelCostForm, { cost: { label: 'SumUp', kind: 'percent', amount: 200 }, submit }) })
        .use(createI18n({ legacy: false, locale: 'fr', messages: { fr: { channels, common, ui } } })).mount(host);
    await nextTick();

    const input = host.querySelector(`input[aria-label="${channels.costs.amount}"]`);
    input.value = '1.75';
    ['input', 'change', 'blur'].forEach((name) => input.dispatchEvent(new Event(name, { bubbles: true })));
    await nextTick();
    host.querySelector('form').dispatchEvent(new Event('submit', { cancelable: true }));

    await vi.waitFor(() => expect(submit).toHaveBeenCalledWith({ label: 'SumUp', kind: 'percent', amount: 175 }));
});
