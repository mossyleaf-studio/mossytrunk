import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, expect, it, vi } from 'vitest';
import channels from '../../../i18n/fr/channels.json';
import common from '../../../i18n/fr/common.json';
import ui from '../../../i18n/fr/ui.json';
import ChannelCostForm from './ChannelCostForm.vue';
import { field, find } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;

afterEach(() => host.remove());

it('keeps a percentage typed to the hundredth', async () => {
    const submit = vi.fn().mockResolvedValue(undefined);
    host = document.createElement('div');
    document.body.append(host);
    createApp({ render: () => h(ChannelCostForm, { cost: { id: 'c1', label: 'SumUp', kind: 'percent', amount: 200 }, submit }) })
        .use(createI18n({ legacy: false, locale: 'fr', messages: { fr: { channels, common, ui } } })).mount(host);
    await nextTick();

    const input = field(`input[aria-label="${channels.costs.amount}"]`, host);
    input.value = '1.75';
    ['input', 'change', 'blur'].forEach((name) => input.dispatchEvent(new Event(name, { bubbles: true })));
    await nextTick();
    find('form', host).dispatchEvent(new Event('submit', { cancelable: true }));

    await vi.waitFor(() => expect(submit).toHaveBeenCalledWith({ label: 'SumUp', kind: 'percent', amount: 175 }));
});
