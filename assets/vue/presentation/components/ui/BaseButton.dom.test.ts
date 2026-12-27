import { createApp, h, nextTick, ref, type App, type VNodeChild } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import common from '../../../i18n/fr/common.json';
import ui from '../../../i18n/fr/ui.json';
import BaseCheckbox from './BaseCheckbox.vue';
import BaseButton from './BaseButton.vue';
import ConfirmButton from './ConfirmButton.vue';
import { find, found } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

const mount = (render: () => VNodeChild) => {
    const host = document.body.appendChild(document.createElement('div'));
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, ui } } });
    app = createApp({ render }).use(i18n);
    app.mount(host);
    return new Promise((resolve) => setTimeout(resolve, 2));
};

describe('a button its own action removes', () => {
    it('leaves focus on the control that replaced it, after the confirmation has closed', async () => {
        const done = ref(false);
        await mount(() => (done.value
            ? h(BaseButton, { key: 'plan', class: 'plan' }, () => 'Planifier')
            : h(ConfirmButton, { key: 'remove', label: 'Retirer', message: 'Retirer ?' })));
        const trigger = find('button');
        trigger.focus();
        trigger.click();
        await vi.waitFor(() => expect(document.querySelector('[role="alertdialog"] button')).not.toBeNull());
        find('[role="alertdialog"] button').click();
        await vi.waitFor(() => expect(document.activeElement).toBe(trigger));

        done.value = true;

        await vi.waitFor(() => expect(document.activeElement).toBe(document.querySelector('.plan')));
    });
});

describe('a button that opts out of keeping focus', () => {
    it('leaves focus on the page when it is replaced, so the focus check reports it', async () => {
        const replaced = ref(false);
        await mount(() => h(BaseButton, { key: replaced.value ? 'edit' : 'plan', keepFocus: false }, () => 'Planifier'));
        find('button').focus();

        replaced.value = true;
        await new Promise((resolve) => setTimeout(resolve));

        expect(document.activeElement).toBe(document.body);
    });
});

describe('BaseCheckbox', () => {
    it('announces itself unavailable and ignores the tick while a save runs', async () => {
        const tick = vi.fn();
        await mount(() => h(BaseCheckbox, { modelValue: false, unavailable: true, 'onUpdate:modelValue': tick }));
        const box = found(document.querySelector('[role="checkbox"]'), HTMLButtonElement);

        box.click();

        expect(box.getAttribute('aria-disabled')).toBe('true');
        expect(box.disabled).toBe(false);
        expect(tick).not.toHaveBeenCalled();
    });
});

describe('a saved button', () => {
    it('shows its label until saved, then the saved text in its place', async () => {
        const saved = ref(false);
        await mount(() => h(BaseButton, { saved: saved.value }, () => 'Enregistrer'));
        const hidden = () => [find('.button__label').classList.contains('button__label--replaced'), !find('.button__saved').classList.contains('button__saved--shown')];
        expect(hidden()).toEqual([false, true]);

        saved.value = true;
        await nextTick();

        expect(hidden()).toEqual([true, false]);
        expect(find('.button__saved').textContent.trim()).toBe(common.saved);
    });
});
