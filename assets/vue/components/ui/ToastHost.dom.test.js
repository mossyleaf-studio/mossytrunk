import { createApp, h } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { resetToastsForTests, useToast } from '../../composables/useToast.ts';
import ui from '../../i18n/fr/ui.json';
import ToastHost from './ToastHost.vue';

let app;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
    resetToastsForTests();
});

const announcements = (message) => [...document.querySelectorAll('[role="alert"], [role="status"]')]
    .filter((region) => !region.closest('[aria-hidden="true"]') && region.textContent.includes(message));

describe('ToastHost', () => {
    it.each([['success', 'polite'], ['error', 'assertive']])('announces a toast of type %s to screen readers once, %s', async (type, urgency) => {
        const host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { ui, common: { close: 'Fermer' } } } });
        app = createApp({ render: () => h(ToastHost) }).use(i18n);
        app.mount(host);

        useToast()[type]('Produit enregistré');

        await vi.waitFor(() => expect(document.querySelector('[aria-live]')?.textContent).toContain('Produit enregistré'));
        expect(announcements('Produit enregistré')).toHaveLength(1);
        expect(announcements('Produit enregistré')[0].getAttribute('aria-live')).toBe(urgency);
    });
});
