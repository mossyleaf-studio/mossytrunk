import { createApp, h, nextTick, ref, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoryVariantsEditor from './CategoryVariantsEditor.vue';
import { field, find } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

async function typeNewName(rename: (from: string, to: string) => Promise<unknown>, to: string) {
    const host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    const editor = ref<InstanceType<typeof CategoryVariantsEditor> | null>(null);
    const variants = ref(['Nuit']);
    app = createApp({
        render: () => h(TooltipProvider, null, () => h(CategoryVariantsEditor, {
            ref: editor,
            modelValue: variants.value,
            'onUpdate:modelValue': (value: string[]) => (variants.value = value),
            rename,
        })),
    }).use(i18n);
    app.mount(host);
    await nextTick();
    find('button[aria-label="products.categories.variants.rename"]', host).click();
    await nextTick();
    const input = field('.category-variants__rename', host);
    input.scrollIntoView = vi.fn();
    input.value = to;
    input.dispatchEvent(new Event('input'));
    const commit = (): unknown => present(editor.value ?? undefined).commit();

    return { host, commit, variants, input };
}

describe('CategoryVariantsEditor, rename pending at submit', () => {
    it('waits for the rename being saved before letting the submit go', async () => {
        let done: ((value: unknown) => void) | undefined;
        const rename = vi.fn(() => new Promise((resolve) => (done = resolve)));
        const { commit, variants, input } = await typeNewName(rename, 'Soir');
        input.dispatchEvent(new Event('blur'));

        const committed = Promise.resolve(commit());
        const settled = vi.fn();
        void committed.then(settled);
        await new Promise((resolve) => setTimeout(resolve));
        expect(settled).not.toHaveBeenCalled();
        present(done)(undefined);

        expect(await committed).toBe(true);
        expect(variants.value).toEqual(['Soir']);
        expect(rename).toHaveBeenCalledOnce();
    });

    it('refuses the submit and keeps the typed name when the pending rename is refused', async () => {
        const { host, commit, variants } = await typeNewName(async () => { throw new Error('refused'); }, 'Soir');

        expect(await commit()).toBe(false);
        await nextTick();
        expect(find('li [role="alert"]', host).textContent).toContain('refused');
        expect(field('.category-variants__rename', host).value).toBe('Soir');
        expect(find('.category-variants__rename', host).getAttribute('aria-invalid')).toBe('true');
        expect(variants.value).toEqual(['Nuit']);
    });
});
