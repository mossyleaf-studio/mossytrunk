import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import common from '../../../i18n/fr/common.json';
import settings from '../../../i18n/fr/settings.json';
import ui from '../../../i18n/fr/ui.json';
import ContributionRatesForm from './ContributionRatesForm.vue';
import { field, find, found } from '../../domHarness.ts';
import type { ContributionYear } from '../../../domain/accounting.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;

afterEach(() => host.remove());

function mount(submit: (years: ContributionYear[]) => Promise<unknown>) {
    host = document.createElement('div');
    document.body.append(host);
    const years = [{ year: 2026, sales: 1280, commissions: 1217 }, { year: 2025, sales: 1230, commissions: 1200 }];
    createApp({ render: () => h(ContributionRatesForm, { years, submit }) }).use(createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, settings, ui } } })).mount(host);
}

async function type(label: string, value: string) {
    const input = field(`input[aria-label="${label}"]`, host);
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    input.dispatchEvent(new Event('blur', { bubbles: true }));
    await nextTick();
}

const send = async () => {
    find('form', host).dispatchEvent(new Event('submit', { cancelable: true }));
    await vi.waitFor(() => expect(found(host.querySelector('fieldset'), HTMLFieldSetElement).disabled).toBe(false));
};

describe('ContributionRatesForm', () => {
    it('sends every year in basis points, with the changed rate kept to the hundredth', async () => {
        const submit = vi.fn().mockResolvedValue(undefined);
        mount(submit);
        await nextTick();

        await type('Taux sur les ventes en 2026', '12.34');
        await send();

        expect(submit).toHaveBeenCalledWith([{ year: 2026, sales: 1234, commissions: 1217 }, { year: 2025, sales: 1230, commissions: 1200 }]);
    });

    it('asks for a rate left empty', async () => {
        const submit = vi.fn<() => Promise<void>>();
        mount(submit);
        await nextTick();

        await type('Taux sur les commissions en 2025', '');
        await send();

        expect(submit).not.toHaveBeenCalled();
        expect(host.textContent).toContain(settings.contributions.required);
    });
});
