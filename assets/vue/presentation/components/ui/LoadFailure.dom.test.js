import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import common from '../../../i18n/fr/common.json';
import LoadFailure from './LoadFailure.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => host.remove());

async function mount(status, linked = false) {
    host = document.createElement('div');
    document.body.append(host);
    const error = Object.assign(new Error('Base indisponible'), { status });
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common } } });
    createApp({ render: () => h(LoadFailure, { error, linked }) }).use(i18n).mount(host);
    await nextTick();
}

const retry = () => [...host.querySelectorAll('button')].find((button) => button.textContent.trim() === common.retry);

describe('LoadFailure', () => {
    it('offers a retry on a 404 that nothing links away from', async () => {
        await mount(404);
        expect(host.textContent).toContain(common.notFound);
        expect(retry()).toBeDefined();
    });

    it('offers no retry on a 404 with a back link', async () => {
        await mount(404, true);
        expect(host.textContent).toContain(common.notFound);
        expect(retry()).toBeUndefined();
    });

    it('says why another failure happened and offers a retry', async () => {
        await mount(500, true);
        expect(host.querySelector('[role="alert"]').textContent).toContain(`${common.loadFailed} Base indisponible`);
        expect(retry()).toBeDefined();
    });
});
