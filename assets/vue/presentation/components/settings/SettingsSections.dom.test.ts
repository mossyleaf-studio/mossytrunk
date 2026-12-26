import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import settings from '../../../i18n/fr/settings.json';
import SettingsSections from './SettingsSections.vue';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;

afterEach(() => host.remove());

describe('SettingsSections', () => {
    it('links the sections of the page, moves focus to the one clicked and ends on the changelog', async () => {
        host = document.createElement('div');
        document.body.append(host);
        ['services', 'references', 'planning', 'mossydew', 'contributions', 'documents', 'appearance', 'display'].forEach((id) => {
            const section = document.createElement('section');
            section.id = id;
            section.tabIndex = -1;
            section.scrollIntoView = vi.fn();
            host.append(section);
        });
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { settings } } });
        const nav = document.createElement('div');
        host.append(nav);
        createApp({ render: () => h(SettingsSections) }).use(i18n).mount(nav);
        await nextTick();

        const links = [...nav.querySelectorAll('a')];
        expect(links.map((link) => link.textContent.trim())).toEqual(['Services connectés', 'Références', 'Planning', 'MossyDew', 'Cotisations', 'Devis et factures', 'Apparence', 'Affichage', 'Nouveautés']);
        expect(links.map((link) => link.getAttribute('href'))).toEqual(['#services', '#references', '#planning', '#mossydew', '#contributions', '#documents', '#appearance', '#display', '/settings/changelog']);

        present(links[1]).click();
        expect(document.activeElement).toBe(host.querySelector('#references'));
    });
});
