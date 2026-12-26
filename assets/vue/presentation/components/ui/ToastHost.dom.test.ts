import { createApp, h, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { resetToastsForTests, useToast } from '../../../application/useToast.ts';
import ui from '../../../i18n/fr/ui.json';
import ToastHost from './ToastHost.vue';
import { focus, popIn, pressEscape, question, unmountModal } from './modalHarness.ts';
import { findAll, found } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
    resetToastsForTests();
});

const mountHost = () => {
    const host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { ui, common: { close: 'Fermer' } } } });
    app = createApp({ render: () => h(ToastHost) }).use(i18n);
    app.mount(host);
};

const announcements = (message: string) => findAll('[role="alert"], [role="status"]')
    .filter((region) => !region.closest('[aria-hidden="true"]') && region.textContent.includes(message));

describe('ToastHost', () => {
    it.each<['success' | 'error', string]>([['success', 'polite'], ['error', 'assertive']])('announces a toast of type %s to screen readers once, %s', async (type, urgency) => {
        mountHost();

        useToast()[type]('Produit enregistré');

        await vi.waitFor(() => expect(document.querySelector('[aria-live]')?.textContent).toContain('Produit enregistré'));
        expect(announcements('Produit enregistré')).toHaveLength(1);
        expect(present(announcements('Produit enregistré')[0]).getAttribute('aria-live')).toBe(urgency);
    });

    it('leaves Escape to the pop-in under a success toast', async () => {
        mountHost();
        const open = await popIn(() => h('input', { class: 'name' }));
        useToast().success('Enregistré');
        await vi.waitFor(() => expect(document.querySelector('[data-test="toast"]')).not.toBeNull());

        await pressEscape(focus('.name'));

        expect(open.value).toBe(false);
        unmountModal();
    });

    it('takes the first Escape over an open pop-in, which keeps what was typed', async () => {
        mountHost();
        const open = await popIn(() => h('input', { class: 'name' }));
        const field = found(focus('.name'), HTMLInputElement);
        field.value = 'Affiche';
        useToast().error('Raté');
        await vi.waitFor(() => expect(document.querySelector('[data-test="toast"]')).not.toBeNull());

        await pressEscape(field);

        expect(useToast().toasts).toHaveLength(0);
        expect(open.value).toBe(true);
        expect(question()).toBeNull();
        expect(field.value).toBe('Affiche');

        await pressEscape(field);

        expect(open.value).toBe(false);
        unmountModal();
    });

    it('gives focus back to the control used before once closed from its focused button', async () => {
        mountHost();
        const before = document.body.appendChild(document.createElement('button'));
        before.focus();
        useToast().error('Raté');
        await vi.waitFor(() => expect(document.querySelector('.toast__close')).not.toBeNull());
        const close = focus('.toast__close');

        close.click();

        await vi.waitFor(() => expect(document.activeElement).toBe(before));
    });
});
