import { defineComponent, h, ref, type Component, type VNodeChild } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { anyFormDirty } from '../../../application/dirtyForms.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import CategoryVariantsEditor from '../products/CategoryVariantsEditor.vue';
import VariantsInput from '../products/VariantsInput.vue';
import { focus, popIn, pressEscape, question, settle, unmountModal } from './modalHarness.ts';
import { find, found } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

afterEach(unmountModal);

const act = (run: (element: HTMLElement) => void) => async (element: HTMLElement) => {
    run(element);
    await settle();
    await settle();
};
const click = act((element) => element.click());
const type = (field: HTMLElement, value: string) => {
    const input = found(field, HTMLInputElement);
    input.value = value;
    input.dispatchEvent(new Event('input'));
};

const formHolding = (component: Component, initial: string[], props: Record<string, unknown> = {}) => {
    const variants = ref(initial);
    const Form = defineComponent(() => {
        useFormDirty(ref(false), () => variants.value);
        return () => h(component, { ...props, modelValue: variants.value, 'onUpdate:modelValue': (labels: string[]) => { variants.value = labels; } });
    });
    return () => h(Form);
};
const variantsInput = (initial: string[] = []) => formHolding(VariantsInput, initial);
const categoryVariants = () => formHolding(CategoryVariantsEditor, [], { rename: async () => {} });
const pressBeside = () => act((modal) => modal.dispatchEvent(new PointerEvent('pointerdown', { button: 0, bubbles: true, cancelable: true, pointerType: 'mouse' })))(find('.modal'));
const cross = () => click(find('.modal__close'));

describe.each<[string, () => () => VNodeChild, string]>([
    ['a variants input', () => variantsInput(), '.variants-input__field'],
    ['the category variants field', categoryVariants, '.category-variants__new input'],
])('BaseModal with text typed in %s', (_name, make, selector) => {
    const typed = async (value: string) => {
        const open = await popIn(make());
        const field = focus(selector);
        type(field, value);
        await settle();
        return { open, field };
    };

    it.each<[string, (field: HTMLElement) => Promise<void>]>([['Escape', (field) => pressEscape(field)], ['its cross', cross]])('asks before %s drops it', async (_way, close) => {
        const { open, field } = await typed('Holo');

        await close(field);

        expect(question()?.textContent).toContain('Abandonner la saisie ?');
        expect(open.value).toBe(true);
        expect(anyFormDirty()).toBe(true);
    });

    it('stays open on a press beside it', async () => {
        const { open } = await typed('Holo');

        await pressBeside();

        expect(open.value).toBe(true);
        expect(question()).toBeNull();
    });

    it.each([['only spaces', '   '], ['text then erased', '']])('closes at once with %s', async (_case, value) => {
        const { open, field } = await typed('Holo');
        type(field, value);
        await settle();

        await pressEscape(field);

        expect(question()).toBeNull();
        expect(open.value).toBe(false);
        expect(anyFormDirty()).toBe(false);
    });
});

describe('BaseModal with a variant the input refuses', () => {
    it('counts it as typed', async () => {
        const open = await popIn(variantsInput(['A3']));
        const field = focus('.variants-input__field');
        type(field, 'A3');
        await settle();

        await pressEscape(field);

        expect(question()).not.toBeNull();
        expect(open.value).toBe(true);
    });
});
