import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DesignRows from './DesignRows.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

const design = (overrides = {}) => ({
    id: 'd1',
    name: 'Lichen',
    status: 'in_progress',
    current: true,
    validatedAt: '2026-05-01T10:00:00+00:00',
    adaptationsDone: 0,
    adaptationsTotal: 0,
    declinations: [],
    ...overrides,
});
const declined = (done, total) => ({ adaptationsDone: done, adaptationsTotal: total, declinations: [{ id: 'x', gabarit: { name: 'Affiche' } }, { id: 'y', gabarit: { name: 'Sticker' } }] });

let host;
let opened;

const mountRows = async (props) => {
    host = document.createElement('div');
    document.body.append(host);
    opened = ref(null);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(DesignRows, { ...props, onOpen: (key) => { opened.value = key; } }) }).use(i18n).mount(host);
    await nextTick();
};

const cells = (row) => [...row.querySelectorAll('td')].map((cell) => cell.textContent.trim());
const bodyRows = () => [...host.querySelectorAll('tbody tr')];

afterEach(() => host.remove());

describe('DesignRows', () => {
    it('says a design without declination is not declined yet, once, with no gabarit and no bar', async () => {
        await mountRows({ designs: [design()] });

        expect(cells(bodyRows()[0])).toEqual(['Lichen', '', 'designs.notDeclined', 'designs.onBench']);
        expect(host.querySelector('[role="progressbar"]')).toBeNull();
    });

    it('shows the adaptations left with a bar and the gabarits', async () => {
        await mountRows({ designs: [design(declined(1, 5))] });

        const [, gabarits, progress, state] = cells(bodyRows()[0]);
        expect([gabarits, progress, state]).toEqual(['Affiche, Sticker', 'designs.workbench.remaining', 'designs.onBench']);
        expect(host.querySelector('[role="progressbar"]')).not.toBeNull();
    });

    it('is ready when every adaptation is done', async () => {
        await mountRows({ designs: [design(declined(5, 5))] });

        expect(cells(bodyRows()[0]).slice(2)).toEqual(['designs.workbench.ready', 'designs.rows.ready']);
    });

    it('says set aside whatever the progress', async () => {
        await mountRows({ designs: [design({ ...declined(5, 5), current: false })] });

        expect(cells(bodyRows()[0]).slice(2)).toEqual(['designs.workbench.ready', 'designs.setAside']);
    });

    it('says when a validated design was released and shows no progress for it', async () => {
        await mountRows({ designs: [design({ ...declined(5, 5), status: 'validated' })] });

        expect(cells(bodyRows()[0]).slice(2)).toEqual(['', 'designs.validatedOn']);
    });

    it('lists the collections as bands of one table and opens one from its name', async () => {
        await mountRows({
            groups: [
                { key: 'c1', name: 'Sous-bois', designs: [design({ id: 'a', name: 'Lichen' })] },
                { key: 'none', name: 'Sans collection', designs: [design({ id: 'b', name: 'Héron' })] },
            ],
        });

        expect(host.querySelectorAll('table')).toHaveLength(1);
        expect(host.querySelectorAll('thead')).toHaveLength(1);
        expect(bodyRows().map((row) => cells(row)[0])).toEqual(['Sous-bois', 'Lichen', 'Sans collection', 'Héron']);

        host.querySelectorAll('tbody button')[1].click();
        expect(opened.value).toBe('none');
    });

    it('says there is no design when nothing is listed', async () => {
        await mountRows({ designs: [], empty: 'rien' });

        expect(host.textContent).toContain('rien');
        expect(host.querySelector('table')).toBeNull();
    });
});
