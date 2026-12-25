import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoryVariantsEditor from './CategoryVariantsEditor.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let host;
let app;

afterEach(() => {
    app.unmount();
    host.remove();
    document.body.innerHTML = '';
});

async function mount(props) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    const editor = ref(null);
    const variants = ref(['Nuit']);
    app = createApp({
        render: () => h(TooltipProvider, null, () => h(CategoryVariantsEditor, {
            ref: editor,
            modelValue: variants.value,
            'onUpdate:modelValue': (value) => (variants.value = value),
            rename: vi.fn(),
            ...props,
        })),
    }).use(i18n);
    app.mount(host);
    await nextTick();

    const input = host.querySelector('input[aria-label="products.categories.variants.newVariant"]');
    input.scrollIntoView = vi.fn();

    return { editor, variants, input };
}

async function type(input, text) {
    input.focus();
    input.value = text;
    input.dispatchEvent(new Event('input'));
    input.blur();
    await nextTick();
}

describe('CategoryVariantsEditor', () => {
    it('keeps the variant being typed when the variants arrive again', async () => {
        const { variants, input } = await mount();
        input.value = 'Jour';
        input.dispatchEvent(new Event('input'));

        variants.value = ['Nuit', 'Aube'];
        await nextTick();

        expect(input.value).toBe('Jour');
    });

    it('keeps the new name being typed for a variant when the variants arrive again', async () => {
        const { variants } = await mount();
        host.querySelector('button[aria-label="products.categories.variants.rename"]').click();
        await nextTick();
        const field = host.querySelector('.category-variants__rename');
        field.value = 'Soir';
        field.dispatchEvent(new Event('input'));

        variants.value = ['Nuit', 'Aube'];
        await nextTick();

        expect(host.querySelector('.category-variants__rename').value).toBe('Soir');
    });

    it('adds a typed variant when the field is left', async () => {
        const { variants, input } = await mount();

        await type(input, ' Jour ');
        await type(input, '  ');

        expect(variants.value).toEqual(['Nuit', 'Jour']);
        expect(input.value.trim()).toBe('');
        expect(host.querySelector('[role="alert"]')).toBeNull();
    });

    it('keeps the duplicate message and refuses one submit while a duplicate is typed', async () => {
        const { editor, variants, input } = await mount();

        await type(input, 'nuit');
        host.querySelector('button[aria-label="products.categories.variants.add"]').click();
        await nextTick();

        expect(host.textContent).toContain('products.categories.variants.duplicate');
        expect(await editor.value.commit()).toBe(false);
        await nextTick();
        expect(host.textContent).toContain('products.categories.variants.duplicate');
        expect(await editor.value.commit()).toBe(true);
        expect(variants.value).toEqual(['Nuit']);
        expect(input.scrollIntoView).toHaveBeenCalledOnce();
    });

    it('drops the duplicate message once the field is retyped', async () => {
        const { variants, input } = await mount();

        await type(input, 'nuit');
        await type(input, '');

        expect(host.querySelector('[role="alert"]')).toBeNull();
        expect(variants.value).toEqual(['Nuit']);
    });

    it('adds nothing on leaving the field when each add is saved at once', async () => {
        const persistAdd = vi.fn(async () => {});
        const { input } = await mount({ persistAdd });

        await type(input, 'Jour');

        expect(persistAdd).not.toHaveBeenCalled();
    });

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
