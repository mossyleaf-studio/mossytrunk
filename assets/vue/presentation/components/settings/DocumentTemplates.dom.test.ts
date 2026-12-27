import { createApp, h, nextTick, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import common from '../../../i18n/fr/common.json';
import settings from '../../../i18n/fr/settings.json';
import ui from '../../../i18n/fr/ui.json';
import DocumentTemplates from './DocumentTemplates.vue';
import { find, withText } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let app: App;
let host: HTMLElement;

afterEach(() => {
    app.unmount();
    host.remove();
});

const settle = () => new Promise((resolve) => setTimeout(resolve, 20));

describe('DocumentTemplates', () => {
    it('opens the preview at once, says it is loading and gives the focus back to its button', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, settings, ui } } });
        const preview = vi.fn(() => new Promise<never>(() => {}));
        app = createApp({ render: () => h(DocumentTemplates, { templates: { quote: true, invoice: false }, upload: vi.fn(), preview, reload: vi.fn() }) }).use(i18n);
        app.mount(host);
        const button = withText(host.querySelectorAll('button'), 'Aperçu du devis');

        button.focus();
        button.click();
        await nextTick();

        expect(document.body.textContent).toContain(settings.documents.templates.previewLoading);
        find('.modal__close').click();
        await settle();
        expect(document.activeElement).toBe(button);
    });

    it('stays closed when the PDF arrives after it was closed', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, settings, ui } } });
        let arrive: (preview: { pdf: string; missingFonts: string[] }) => void = () => {};
        const preview = vi.fn(() => new Promise<{ pdf: string; missingFonts: string[] }>((resolve) => { arrive = resolve; }));
        const created = vi.spyOn(URL, 'createObjectURL');
        app = createApp({ render: () => h(DocumentTemplates, { templates: { quote: true, invoice: false }, upload: vi.fn(), preview, reload: vi.fn() }) }).use(i18n);
        app.mount(host);

        withText(host.querySelectorAll('button'), 'Aperçu du devis').click();
        await nextTick();
        find('.modal__close').click();
        arrive({ pdf: btoa('pdf'), missingFonts: [] });
        await settle();

        expect(created).not.toHaveBeenCalled();
        expect(document.querySelector('iframe')).toBeNull();
    });
});
