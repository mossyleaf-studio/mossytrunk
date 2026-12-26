import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoriesModal from './CategoriesModal.vue';
import { find } from '../../domHarness.ts';
import { aCategory } from '../../recordsHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const archive = vi.fn(() => new Promise<never>(() => {}));
const category = aCategory({ name: 'Poster', code: 'PO' });

vi.mock('../../../application/useCategoryWrites.ts', () => ({
    useCategoryWrites: () => ({ create: vi.fn(), update: vi.fn(), archive, restore: vi.fn(), remove: vi.fn() }),
}));

let host: HTMLElement;

afterEach(() => {
    host.remove();
    archive.mockClear();
});

describe('CategoriesModal', () => {
    it('posts an archive once when the archive button is pressed twice', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(TooltipProvider, null, () => h(CategoriesModal, { open: true, categories: [category] })) }).use(i18n).mount(host);
        await nextTick();
        const button = find('button[aria-label="products.categories.archive"]');

        button.click();
        await nextTick();
        button.click();
        await nextTick();

        expect(archive).toHaveBeenCalledOnce();
    });
});
