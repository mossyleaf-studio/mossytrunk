import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoryVariantsEditor from './CategoryVariantsEditor.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

let host;
let app;

afterEach(() => {
    app.unmount();
    host.remove();
    document.body.innerHTML = '';
});

describe('CategoryVariantsEditor', () => {
    it('asks before removing a variant that leaves every product at once', async () => {
        const persistRemove = vi.fn(async () => {});
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        app = createApp({
            render: () => h(TooltipProvider, null, () => h(CategoryVariantsEditor, { modelValue: ['Nuit'], rename: vi.fn(), persistRemove })),
        }).use(i18n);
        app.mount(host);
        await nextTick();

        host.querySelector('button[aria-label="products.categories.variants.remove"]').click();
        await nextTick();
        expect(persistRemove).not.toHaveBeenCalled();

        [...document.querySelectorAll('[role="alertdialog"] button')].find((button) => button.textContent.trim() === 'products.categories.variants.remove').click();
        await nextTick();
        expect(persistRemove).toHaveBeenCalledWith('Nuit');
    });
});
