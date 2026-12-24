import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it } from 'vitest';
import common from '../../i18n/fr/common.json';
import ui from '../../i18n/fr/ui.json';
import DataTable from './DataTable.vue';

let app;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

function mount(count, props = {}) {
    const items = Array.from({ length: count }, (_, index) => `ligne ${index + 1}`);
    const host = document.createElement('div');
    document.body.append(host);
    app = createApp({
        render: () => h(DataTable, { items, ...props }, { default: ({ rows }) => rows.map((row) => h('tr', { key: row }, [h('td', row)])) }),
    }).use(createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, ui } } }));
    app.mount(host);
}

const rows = () => [...document.querySelectorAll('tbody tr')].map((row) => row.textContent);
const pagination = () => document.querySelector('nav');

describe('DataTable', () => {
    it('lists up to 20 rows without pagination', () => {
        mount(20);

        expect(rows()).toHaveLength(20);
        expect(pagination()).toBeNull();
    });

    it('paginates by itself above 20 rows', async () => {
        mount(21);

        expect(rows()).toHaveLength(20);
        expect(pagination().textContent).toContain('1–20 sur 21');

        document.querySelector('button[aria-label="Page suivante"]').click();
        await nextTick();

        expect(rows()).toEqual(['ligne 21']);
    });

    it('paginates sooner when asked for a smaller page', () => {
        mount(11, { pageSize: 10 });

        expect(rows()).toHaveLength(10);
        expect(pagination()).not.toBeNull();
    });
});
