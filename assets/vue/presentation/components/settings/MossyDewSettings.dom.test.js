import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import common from '../../../i18n/fr/common.json';
import settings from '../../../i18n/fr/settings.json';
import ui from '../../../i18n/fr/ui.json';
import MossyDewSettings from './MossyDewSettings.vue';

const api = vi.hoisted(() => ({ link: null, projects: null, put: null }));

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));
vi.mock('../../../infrastructure/useApi.ts', () => ({
    useApi: () => ({
        load: async (_url, target) => { target.value = api.link; },
        query: () => api.projects,
        put: (...args) => api.put(...args),
        del: async () => {},
    }),
}));

let app;
let host;

afterEach(() => {
    app.unmount();
    host.remove();
});

const settle = async () => {
    for (let turn = 0; turn < 4; turn += 1) {
        await nextTick();
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
};

const mount = async (link, projects = Promise.resolve([])) => {
    Object.assign(api, { link: { projectId: null, syncedAt: null, error: null, ...link }, projects });
    host = document.createElement('div');
    document.body.append(host);
    app = createApp({ render: () => h(MossyDewSettings) }).use(createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, settings, ui } } }));
    app.mount(host);
    await settle();
};

describe('MossyDewSettings', () => {
    it('marks the token field with what the server says about it', async () => {
        api.put = () => Promise.reject(Object.assign(new Error('token: vide'), { fieldErrors: { token: 'Collez le jeton.' } }));
        await mount({ linked: false });

        host.querySelector('form').dispatchEvent(new Event('submit', { cancelable: true }));
        await settle();

        expect(host.querySelector('form').noValidate).toBe(true);
        expect(host.querySelector('.form-field--invalid').textContent).toContain('Collez le jeton.');
    });

    it('says the projects are loading, without offering a choice yet', async () => {
        await mount({ linked: true, projectId: 'p1' }, new Promise(() => {}));

        const select = host.querySelector('[role="combobox"]');
        expect(select.textContent).toContain('Chargement des projets…');
        expect(select.disabled).toBe(true);
    });

    it('names the chosen project once the projects have arrived', async () => {
        let arrive;
        await mount({ linked: true, projectId: 'p1' }, new Promise((resolve) => { arrive = resolve; }));

        arrive([{ id: 'p1', name: 'Atelier', color: '#000000' }]);
        await settle();

        const select = host.querySelector('[role="combobox"]');
        expect(select.textContent).toContain('Atelier');
        expect(select.disabled).toBe(false);
    });

    it('asks for a project to be created when MossyDew has none', async () => {
        await mount({ linked: true });

        expect(host.textContent).toContain('Créez d’abord un projet dans MossyDew.');
        expect(host.querySelector('[role="combobox"]')).toBeNull();
    });
});
