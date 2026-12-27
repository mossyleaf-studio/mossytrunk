import { createApp, h, nextTick, ref, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ui from '../../../i18n/fr/ui.json';
import TablePagination from './TablePagination.vue';
import { find } from '../../domHarness.ts';

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

describe('TablePagination', () => {
    it('moves focus to the previous page button when the last page leaves « next » unusable', async () => {
        const host = document.body.appendChild(document.createElement('div'));
        const page = ref(1);
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { ui } } });
        app = createApp({ render: () => h(TablePagination, { page: page.value, from: 1, to: 1, total: 2, pageSize: 1, onGo: (value: number) => { page.value = value; } }) }).use(i18n);
        app.mount(host);
        await nextTick();
        const next = find(`[aria-label="${ui.pagination.next}"]`);
        next.focus();

        next.click();

        await vi.waitFor(() => expect(document.activeElement?.getAttribute('aria-label')).toBe(ui.pagination.previous));
    });
});
