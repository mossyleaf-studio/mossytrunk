import { createApp, h, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import StepListEditor from './StepListEditor.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let app;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

describe('StepListEditor', () => {
    it('keeps focus on the button that moved a step up to the first place', async () => {
        const host = document.body.appendChild(document.createElement('div'));
        const steps = ref([{ label: 'Encrage', days: 1 }, { label: 'Couleur', days: 1 }]);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        app = createApp({ render: () => h(TooltipProvider, null, () => h(StepListEditor, { modelValue: steps.value, 'onUpdate:modelValue': (value) => { steps.value = value; } })) }).use(i18n);
        app.mount(host);
        const up = [...document.querySelectorAll('button[aria-label="planning.steps.moveUp"]')][1];
        up.focus();

        up.click();

        await vi.waitFor(() => expect(steps.value[0].label).toBe('Couleur'));
        await vi.waitFor(() => expect(document.activeElement).toBe(up));
    });
});
