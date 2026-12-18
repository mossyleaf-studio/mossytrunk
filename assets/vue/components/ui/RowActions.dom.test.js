import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { Trash2 } from '@lucide/vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import BaseModal from './BaseModal.vue';
import RowActions from './RowActions.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => {
    host.remove();
    document.body.innerHTML = '';
});

const settle = async () => {
    for (let turn = 0; turn < 4; turn += 1) {
        await nextTick();
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
};

describe('RowActions', () => {
    it('returns focus to the trigger when the delete confirmation is cancelled', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        const items = [{ label: 'Supprimer', icon: Trash2, destructive: true, run: vi.fn() }];
        createApp({ render: () => h(TooltipProvider, null, () => h(RowActions, { name: 'Poster', items })) }).use(i18n).mount(host);
        await settle();
        const trigger = host.querySelector('button[aria-haspopup="menu"]');

        trigger.focus();
        trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await settle();
        document.querySelector('[role="menuitem"]').click();
        await settle();
        document.querySelector('[role="alertdialog"] button').click();
        await settle();

        expect(document.querySelector('[role="alertdialog"]')).toBeNull();
        expect(document.activeElement).toBe(trigger);
    });

    it('returns focus to the labelled trigger when a dialog opened from a menu item closes', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        const modalOpen = ref(false);
        const items = [{ label: 'Modifier', run: () => { modalOpen.value = true; } }];
        createApp({
            render: () => h(TooltipProvider, null, () => [
                h(RowActions, { name: 'Etsy', label: 'Plus', items }),
                h(BaseModal, { title: 'Modifier', open: modalOpen.value, 'onUpdate:open': (value) => { modalOpen.value = value; } }),
            ]),
        }).use(i18n).mount(host);
        await settle();
        const trigger = host.querySelector('button[aria-haspopup="menu"]');

        trigger.focus();
        trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await settle();
        document.querySelector('[role="menuitem"]').click();
        await settle();
        document.querySelector('[role="dialog"] .modal__close').click();
        await settle();

        expect(document.querySelector('[role="dialog"]')).toBeNull();
        expect(document.activeElement).toBe(trigger);
    });
});
