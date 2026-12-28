import { createApp, defineComponent, h } from 'vue';
import { createI18n } from 'vue-i18n';
import { describe, expect, it, vi } from 'vitest';
import ReplanLateForm from './ReplanLateForm.vue';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));
vi.mock('../ui/BaseSelect.vue', () => ({
    default: defineComponent({
        props: { options: { type: Array, required: true } },
        setup: (props) => () => h('ul', (props.options as { label: string }[]).map((option) => h('li', { class: 'option' }, option.label))),
    }),
}));
vi.mock('../../../application/useLateWork.ts', () => ({
    useLateWork: () => ({
        preview: async () => ({
            releases: [{
                id: 'r', owner: { kind: 'design', id: 'd', name: 'Renard' }, from: '2026-05-10', fromEvent: 'Salon', fromStatus: 'refused', fromApproximate: false,
                to: null, toEvent: null, toStatus: null, toApproximate: false,
                options: [{ choice: 'e', event: 'Marché', status: 'applied', approximate: false, day: '2027-05-10' }],
            }],
        }),
        replan: async () => {},
    }),
}));

describe('ReplanLateForm', () => {
    it('says the event is refused and suggests no unconfirmed event', async () => {
        const host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        const app = createApp(ReplanLateForm, { releaseIds: ['r'] }).use(i18n);
        app.mount(host);

        await vi.waitFor(() => expect(host.querySelector('.option')).not.toBeNull());
        expect(host.querySelector('.replan-late__hint')?.textContent).toBe('planning.overdue.calledOff.refused');
        expect(host.querySelector('.option')?.textContent).toContain('planning.mark.unconfirmed');
        expect(host.querySelector('.option')?.textContent).not.toContain('planning.overdue.suggested');

        app.unmount();
        host.remove();
    });
});
