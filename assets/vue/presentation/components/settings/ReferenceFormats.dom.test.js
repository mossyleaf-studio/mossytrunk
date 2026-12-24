import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import settings from '../../../i18n/fr/settings.json';
import ReferenceFormats from './ReferenceFormats.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => host.remove());

const formats = [
    { kind: 'order', template: 'CMD-{date}-{random}', example: 'CMD-20260101-AB12' },
    { kind: 'product', template: 'P-{number}', example: 'P-0001' },
];

describe('ReferenceFormats', () => {
    it('lists one row per reference: element, format, example and an edit button', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const edited = [];
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { settings } } });
        createApp({ render: () => h(TooltipProvider, null, () => h(ReferenceFormats, { formats, onEdit: (format) => edited.push(format) })) }).use(i18n).mount(host);
        await nextTick();

        const rows = [...host.querySelectorAll('tbody tr')];
        expect(rows).toHaveLength(2);
        expect([...host.querySelectorAll('thead th')].map((th) => th.textContent.trim())).toEqual(['Élément', 'Format', 'Exemple', 'Actions']);
        expect([...rows[0].querySelectorAll('td')].map((td) => td.textContent.trim()).slice(0, 3)).toEqual(['Commandes', 'CMD-{date}-{random}', 'CMD-20260101-AB12']);

        const edit = rows[1].querySelector('button[aria-label="Modifier le format des produits"]');
        edit.click();
        expect(edited).toEqual([formats[1]]);
    });
});
