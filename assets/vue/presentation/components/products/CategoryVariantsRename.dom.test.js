import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoryVariantsEditor from './CategoryVariantsEditor.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let app;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

async function typeNewName(rename, to) {
    const host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    const editor = ref(null);
    const variants = ref(['Nuit']);
    app = createApp({
        render: () => h(TooltipProvider, null, () => h(CategoryVariantsEditor, {
            ref: editor,
            modelValue: variants.value,
            'onUpdate:modelValue': (value) => (variants.value = value),
            rename,
        })),
    }).use(i18n);
    app.mount(host);
    await nextTick();
    host.querySelector('button[aria-label="products.categories.variants.rename"]').click();
    await nextTick();
    const field = host.querySelector('.category-variants__rename');
    field.scrollIntoView = vi.fn();
    field.value = to;
    field.dispatchEvent(new Event('input'));

    return { host, editor, variants, field };
}

describe('CategoryVariantsEditor, rename pending at submit', () => {
    it('waits for the rename being saved before letting the submit go', async () => {
        let done;
        const rename = vi.fn(() => new Promise((resolve) => (done = resolve)));
        const { editor, variants, field } = await typeNewName(rename, 'Soir');
        field.dispatchEvent(new Event('blur'));

        const committed = Promise.resolve(editor.value.commit());
        const settled = vi.fn();
        committed.then(settled);
        await new Promise((resolve) => setTimeout(resolve));
        expect(settled).not.toHaveBeenCalled();
        done();

        expect(await committed).toBe(true);
        expect(variants.value).toEqual(['Soir']);
        expect(rename).toHaveBeenCalledOnce();
    });

    it('refuses the submit and keeps the typed name when the pending rename is refused', async () => {
        const { host, editor, variants } = await typeNewName(async () => { throw new Error('refused'); }, 'Soir');

        expect(await editor.value.commit()).toBe(false);
        await nextTick();
        expect(host.querySelector('li [role="alert"]').textContent).toContain('refused');
        expect(host.querySelector('.category-variants__rename').value).toBe('Soir');
        expect(host.querySelector('.category-variants__rename').getAttribute('aria-invalid')).toBe('true');
        expect(variants.value).toEqual(['Nuit']);
    });
});
