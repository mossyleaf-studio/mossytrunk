import { createApp, h, nextTick, type App, type VNodeChild } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import common from '../../../i18n/fr/common.json';
import ui from '../../../i18n/fr/ui.json';
import DataTable from './DataTable.vue';
import { find } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let app: App;

afterEach(() => {
    app.unmount();
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

function overflow(scrollWidth: number, clientWidth: number) {
    vi.spyOn(HTMLElement.prototype, 'scrollWidth', 'get').mockReturnValue(scrollWidth);
    vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockReturnValue(clientWidth);
}

function mount(count: number, props: { pageSize?: number } = {}, cell: (row: string) => VNodeChild = (row) => h('td', row)) {
    const items = Array.from({ length: count }, (_, index) => `ligne ${index + 1}`);
    const host = document.createElement('div');
    document.body.append(host);
    app = createApp({
        render: () => h(DataTable, { items, ...props }, { default: ({ rows }: { rows: string[] }) => rows.map((row) => h('tr', { key: row }, [cell(row)])) }),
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
        expect(find('nav').textContent).toContain('1–20 sur 21');

        find('button[aria-label="Page suivante"]').click();
        await nextTick();

        expect(rows()).toEqual(['ligne 21']);
    });

    it('lets the keyboard reach a table that scrolls sideways and holds nothing to focus', async () => {
        overflow(800, 300);
        mount(1);
        await nextTick();

        const area = find('.data-table__scroll');
        expect(area.getAttribute('tabindex')).toBe('0');
        expect(area.getAttribute('role')).toBe('group');
        expect(area.getAttribute('aria-label')).toBe('Tableau à faire défiler');
    });

    it('adds no tab stop to a table that fits', async () => {
        overflow(300, 300);
        mount(1);
        await nextTick();

        expect(find('.data-table__scroll').hasAttribute('tabindex')).toBe(false);
    });

    it('adds no tab stop to a table that holds something to focus', async () => {
        overflow(800, 300);
        mount(1, {}, () => h('td', [h('a', { href: '/' }, 'voir')]));
        await nextTick();

        expect(find('.data-table__scroll').hasAttribute('tabindex')).toBe(false);
    });

    it('paginates sooner when asked for a smaller page', () => {
        mount(11, { pageSize: 10 });

        expect(rows()).toHaveLength(10);
        expect(pagination()).not.toBeNull();
    });
});
