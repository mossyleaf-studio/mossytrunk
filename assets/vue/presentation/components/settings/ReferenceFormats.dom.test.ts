import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import settings from '../../../i18n/fr/settings.json';
import ReferenceFormats from './ReferenceFormats.vue';
import type { ReferenceFormat } from '../../../domain/referenceFormat.ts';
import { present } from '../../../domain/present.ts';
import { find, findAll, textOf } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;

afterEach(() => host.remove());

const format = (kind: string, template: string, example: string): ReferenceFormat => ({ kind, template, example, defaultTemplate: template, tokens: [], existing: 0 });
const formats = [format('order', 'CMD-{date}-{random}', 'CMD-20260101-AB12'), format('product', 'P-{number}', 'P-0001')];

describe('ReferenceFormats', () => {
    it('lists one row per reference: element, format, example and an edit button', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const edited: ReferenceFormat[] = [];
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { settings } } });
        createApp({ render: () => h(TooltipProvider, null, () => h(ReferenceFormats, { formats, onEdit: (chosen: ReferenceFormat) => edited.push(chosen) })) }).use(i18n).mount(host);
        await nextTick();

        const rows = findAll('tbody tr', host);
        expect(rows).toHaveLength(2);
        expect(findAll('thead th', host).map(textOf)).toEqual(['Élément', 'Format', 'Exemple', 'Actions']);
        expect(findAll('td', present(rows[0])).map(textOf).slice(0, 3)).toEqual(['Commandes', 'CMD-{date}-{random}', 'CMD-20260101-AB12']);

        const edit = find('button[aria-label="Modifier le format des produits"]', present(rows[1]));
        edit.click();
        expect(edited).toEqual([formats[1]]);
    });
});
