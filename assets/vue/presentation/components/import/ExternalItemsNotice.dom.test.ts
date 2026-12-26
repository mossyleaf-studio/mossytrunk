import { createApp, h } from 'vue';
import { createI18n } from 'vue-i18n';
import { describe, expect, it } from 'vitest';
import fr from '../../../i18n/fr/import.json';
import ExternalItemsNotice from './ExternalItemsNotice.vue';
import { find } from '../../domHarness.ts';

const render = (services: { label: string; count: number }[]) => {
    const host = document.createElement('div');
    const i18n = createI18n({
        legacy: false,
        locale: 'fr',
        messages: { fr: { import: fr } },
        pluralRules: { fr: (choice: number) => (choice < 2 ? 0 : 1) },
    });
    createApp({ render: () => h(ExternalItemsNotice, { services }) }).use(i18n).mount(host);
    return host;
};

describe('ExternalItemsNotice', () => {
    it('sums the items of two services in one banner and links to the settings', () => {
        const host = render([{ label: 'SumUp', count: 2 }, { label: 'Etsy', count: 3 }]);

        expect(host.querySelectorAll('.notice')).toHaveLength(1);
        expect(host.textContent).toContain('5 articles à associer (SumUp, Etsy)');
        const link = find('a', host);
        expect(link?.getAttribute('href')).toBe('/settings');
        expect(link?.textContent).toBe('Associer →');
    });

    it('names the service when only one has items', () => {
        expect(render([{ label: 'Etsy', count: 1 }]).textContent).toContain('1 article Etsy à associer');
    });
});
