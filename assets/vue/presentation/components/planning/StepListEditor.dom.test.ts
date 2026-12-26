import { createApp, h, ref, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import StepListEditor from './StepListEditor.vue';
import type { PlanningStepSetting } from '../../../domain/planning.ts';
import { findAll } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

describe('StepListEditor', () => {
    it('keeps focus on the button that moved a step up to the first place', async () => {
        const host = document.body.appendChild(document.createElement('div'));
        const step = (label: string): PlanningStepSetting => ({ label, days: 1, perDesign: false, waiting: false });
        const steps = ref([step('Encrage'), step('Couleur')]);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        app = createApp({ render: () => h(TooltipProvider, null, () => h(StepListEditor, { modelValue: steps.value, 'onUpdate:modelValue': (value: PlanningStepSetting[]) => { steps.value = value; } })) }).use(i18n);
        app.mount(host);
        const up = present(findAll('button[aria-label="planning.steps.moveUp"]')[1]);
        up.focus();

        up.click();

        await vi.waitFor(() => expect(present(steps.value[0]).label).toBe('Couleur'));
        await vi.waitFor(() => expect(document.activeElement).toBe(up));
    });
});
