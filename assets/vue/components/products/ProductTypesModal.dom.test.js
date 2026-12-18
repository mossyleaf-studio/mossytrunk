import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ProductTypesModal from './ProductTypesModal.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

const archive = vi.fn(() => new Promise(() => {}));
const type = { id: 't1', name: 'Poster', color: '#000000', code: 'PO', variants: [], archivedVariants: [], archived: false };

vi.mock('../../composables/useProductTypes.ts', () => ({
    useProductTypes: () => ({ types: ref([type]), create: vi.fn(), update: vi.fn(), archive, restore: vi.fn(), remove: vi.fn() }),
}));

let host;

afterEach(() => {
    host.remove();
    archive.mockClear();
});

describe('ProductTypesModal', () => {
    it('posts an archive once when the archive button is pressed twice', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(TooltipProvider, null, () => h(ProductTypesModal, { open: true })) }).use(i18n).mount(host);
        await nextTick();
        const button = document.querySelector('button[aria-label="products.types.archive"]');

        button.click();
        await nextTick();
        button.click();
        await nextTick();

        expect(archive).toHaveBeenCalledOnce();
    });
});
