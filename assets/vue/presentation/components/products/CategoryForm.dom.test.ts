import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoryForm from './CategoryForm.vue';
import { field, find } from '../../domHarness.ts';
import type { CategoryChangesPayload } from '../../../domain/category.ts';
import { aCategory } from '../../recordsHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const print = () => aCategory({ variants: ['A4'] });

let host: HTMLElement;

afterEach(() => host.remove());

describe('CategoryForm given its category a second time', () => {
    it('keeps everything typed', async () => {
        const category = ref(print());
        const submit = vi.fn<(payload: CategoryChangesPayload) => Promise<void>>(async () => {});
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({
            render: () => h(TooltipProvider, null, () => h(CategoryForm, { category: category.value, categories: [category.value], defaultColor: '#000000', renameVariant: vi.fn(), suggestCode: vi.fn(async () => ''), submit })),
        }).use(i18n).mount(host);
        await nextTick();
        const name = field('input[type="text"]', host);
        name.value = 'Affiche';
        name.dispatchEvent(new Event('input'));
        await nextTick();

        category.value = { ...print(), name: 'Tirage', variants: ['A3'] };
        await nextTick();
        find('form', host).dispatchEvent(new Event('submit'));
        await new Promise((resolve) => setTimeout(resolve));

        expect(present(submit.mock.calls[0])[0]).toMatchObject({ name: 'Affiche', variants: ['A4'] });
    });
});
