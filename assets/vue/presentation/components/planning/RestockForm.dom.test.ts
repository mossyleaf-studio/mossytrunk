import { createApp, defineComponent, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import RestockForm from './RestockForm.vue';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));
vi.mock('../purchasing/SupplierSelect.vue', () => ({ default: defineComponent({ setup: () => () => null }) }));
vi.mock('../ui/BaseNumberField.vue', () => ({ default: defineComponent({ setup: () => () => null }) }));
vi.mock('../ui/BaseSelect.vue', () => ({
    default: defineComponent({
        props: { placeholder: { type: String, default: null } },
        setup: (props) => () => h('output', props.placeholder),
    }),
}));

let host: HTMLElement;

afterEach(() => host.remove());

describe('RestockForm', () => {
    it('says there is no upcoming event only once the events are loaded', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const loaded = ref(false);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({
            render: () => h(RestockForm, { suppliers: [], events: [], eventsLoaded: loaded.value, saveSupplier: async () => ({ id: 's1', name: 'Atelier', contact: null, notes: null, leadDays: null }), submit: async () => {} }),
        }).use(i18n).mount(host);
        await nextTick();
        expect(host.textContent).not.toContain('planning.restock.form.noUpcomingEvent');

        loaded.value = true;
        await nextTick();

        expect(host.textContent).toContain('planning.restock.form.noUpcomingEvent');
    });
});
