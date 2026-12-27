import { createApp, h, nextTick, ref, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { Trash2 } from '@lucide/vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import BaseModal from './BaseModal.vue';
import RowActions from './RowActions.vue';
import { useMutation } from '../../../application/useMutation.ts';
import { find } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;
let app: App;

afterEach(() => {
    app.unmount();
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
        app = createApp({ render: () => h(TooltipProvider, null, () => h(RowActions, { name: 'Poster', items })) }).use(i18n);
        app.mount(host);
        await settle();
        const trigger = find('button[aria-haspopup="menu"]', host);

        trigger.focus();
        trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await settle();
        find('[role="menuitem"]').click();
        await settle();
        find('[role="alertdialog"] button').click();
        await settle();

        expect(document.querySelector('[role="alertdialog"]')).toBeNull();
        expect(document.activeElement).toBe(trigger);
    });

    it('returns focus to the labelled trigger when a dialog opened from a menu item closes', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        const modalOpen = ref(false);
        const items = [{ label: 'Modifier', icon: Trash2, run: () => { modalOpen.value = true; } }];
        app = createApp({
            render: () => h(TooltipProvider, null, () => [
                h(RowActions, { name: 'Etsy', label: 'Plus', items }),
                h(BaseModal, { title: 'Modifier', open: modalOpen.value, 'onUpdate:open': (value: boolean) => { modalOpen.value = value; } }),
            ]),
        }).use(i18n);
        app.mount(host);
        await settle();
        const trigger = find('button[aria-haspopup="menu"]', host);

        trigger.focus();
        trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await settle();
        find('[role="menuitem"]').click();
        await settle();
        find('[role="dialog"] .modal__close').click();
        await settle();

        expect(document.querySelector('[role="dialog"]')).toBeNull();
        expect(document.activeElement).toBe(trigger);
    });

    it('opens no menu while a save runs', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        const items = [{ label: 'Supprimer', icon: Trash2, run: vi.fn() }];
        let run: ReturnType<typeof useMutation>['run'] | undefined;
        app = createApp({
            setup: () => {
                ({ run } = useMutation());
                return () => h(TooltipProvider, null, () => h(RowActions, { name: 'Poster', items }));
            },
        }).use(i18n);
        app.mount(host);
        await settle();
        void present(run)(() => new Promise<never>(() => {}));
        await settle();
        const trigger = find('button[aria-haspopup="menu"]', host);

        trigger.focus();
        trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await settle();

        expect(trigger.getAttribute('aria-disabled')).toBe('true');
        expect(document.querySelector('[role="menuitem"]')).toBeNull();
    });
});
