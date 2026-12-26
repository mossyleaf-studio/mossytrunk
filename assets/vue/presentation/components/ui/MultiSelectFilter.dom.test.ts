import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ui from '../../../i18n/fr/ui.json';
import MultiSelectFilter from './MultiSelectFilter.vue';
import { find, findAll, found } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

let host: HTMLElement;

afterEach(() => {
    host.remove();
    document.body.innerHTML = '';
});

const options = [
    { value: 'a', label: 'Print', count: 3 },
    { value: 'b', label: 'Sticker', count: 2 },
    { value: 'c', label: 'Poster', count: 0 },
];

async function mount(initial: string[] = []) {
    host = document.createElement('div');
    document.body.append(host);
    const model = ref(initial);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { ui } } });
    createApp({
        render: () => h(MultiSelectFilter, {
            label: 'Type',
            allLabel: 'Toutes les catégories',
            options,
            resultLabel: '5 produits',
            modelValue: model.value,
            'onUpdate:modelValue': (value: string[]) => { model.value = value; },
        }),
    }).use(i18n).mount(host);
    await nextTick();
    return model;
}

const trigger = () => find('button.multi-select__trigger', host);
const optionNodes = () => findAll('[role="option"]');
const click = async (element: HTMLElement) => {
    element.click();
    await nextTick();
    await nextTick();
};
const open = async () => {
    await click(trigger());
    await vi.waitFor(() => expect(optionNodes()).toHaveLength(options.length));
};

describe('MultiSelectFilter', () => {
    it('keeps the popover open while picking and shows the count', async () => {
        const model = await mount();
        await open();

        await click(present(optionNodes()[0]));
        await click(present(optionNodes()[1]));

        expect(model.value).toEqual(['a', 'b']);
        expect(document.querySelector('.multi-select__content')).not.toBeNull();
        expect(find('.multi-select__badge', trigger()).textContent).toBe('2');
        expect(trigger().textContent).toContain('2 sélectionnés');
        const spoken = present([...trigger().querySelectorAll('*')].find((node) => node.textContent === ', 2 sélectionnés'));
        expect(spoken.closest('[aria-hidden="true"]')).toBeNull();
        expect(find('.multi-select__all').getAttribute('aria-checked')).toBe('mixed');
        expect(find('.multi-select__all').textContent).toContain('2 sur 3');
    });

    it('clears the pick from the all line and from Effacer', async () => {
        const model = await mount(['a', 'b']);
        await open();

        await click(find('.multi-select__all'));
        expect(model.value).toEqual([]);

        await click(present(optionNodes()[0]));
        await click(find('.multi-select__clear'));
        expect(model.value).toEqual([]);
    });

    it('drops a picked value that is no longer an option', async () => {
        const model = await mount(['a', 'gone']);

        expect(model.value).toEqual(['a']);
    });

    it('closes on Escape and returns focus to the trigger', async () => {
        await mount();
        trigger().focus();
        await open();
        present(optionNodes()[0]).focus();

        found(document.activeElement, Element).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await new Promise((resolve) => setTimeout(resolve, 0));
        await nextTick();

        expect(document.querySelector('.multi-select__content')).toBeNull();
        expect(document.activeElement).toBe(trigger());
    });
});
