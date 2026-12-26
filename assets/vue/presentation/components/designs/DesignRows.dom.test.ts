import { createApp, h, nextTick, ref, type Ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DesignRows from './DesignRows.vue';
import { findAll, textOf } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';
import { toCents } from '../../../domain/cents.ts';
import type { Design, Rendition } from '../../../domain/design.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const design = (overrides: Partial<Design> = {}): Design => ({
    id: 'd1',
    name: 'Lichen',
    notes: null,
    status: 'in_progress',
    current: true,
    readyToValidate: false,
    collection: null,
    validatedAt: '2026-05-01T10:00:00+00:00',
    variants: [],
    archivedVariants: [],
    renditions: [],
    ...overrides,
});
const rendition = (id: string, name: string): Rendition => ({ id, category: { id, name, prefixesNames: false }, productName: name, displayName: name, sellingPrice: toCents(5), formats: [], productId: null });
const declined = { readyToValidate: true, renditions: [rendition('x', 'Affiche'), rendition('y', 'Sticker')] };

let host: HTMLElement;
let opened: Ref<string | null>;

const mountRows = async (props: InstanceType<typeof DesignRows>['$props']) => {
    host = document.createElement('div');
    document.body.append(host);
    opened = ref<string | null>(null);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(DesignRows, { ...props, onOpen: (key: string) => { opened.value = key; } }) }).use(i18n).mount(host);
    await nextTick();
};

const cells = (row: ParentNode | undefined) => findAll('td', present(row)).map(textOf);
const bodyRows = () => [...host.querySelectorAll('tbody tr')];

afterEach(() => host.remove());

describe('DesignRows', () => {
    it('says a design without rendition is not declined yet', async () => {
        await mountRows({ designs: [design()] });

        expect(cells(bodyRows()[0])).toEqual(['Lichen', '', 'designs.notDeclined']);
    });

    it('lists the categories and says a declined design is ready', async () => {
        await mountRows({ designs: [design(declined)] });

        expect(cells(bodyRows()[0])).toEqual(['Lichen', 'Affiche, Sticker', 'designs.rows.ready']);
    });

    it('says on the bench while two products would share a name', async () => {
        await mountRows({ designs: [design({ ...declined, readyToValidate: false })] });

        expect(cells(bodyRows()[0])[2]).toBe('designs.onBench');
    });

    it('says set aside even when ready', async () => {
        await mountRows({ designs: [design({ ...declined, current: false })] });

        expect(cells(bodyRows()[0])[2]).toBe('designs.setAside');
    });

    it('says when a validated design was released', async () => {
        await mountRows({ designs: [design({ ...declined, status: 'validated' })] });

        expect(cells(bodyRows()[0])[2]).toBe('designs.validatedOn');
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

        present(findAll('tbody button', host)[1]).click();
        expect(opened.value).toBe('none');
    });

    it('says there is no design when nothing is listed', async () => {
        await mountRows({ designs: [], empty: 'rien' });

        expect(host.textContent).toContain('rien');
        expect(host.querySelector('table')).toBeNull();
    });
});
