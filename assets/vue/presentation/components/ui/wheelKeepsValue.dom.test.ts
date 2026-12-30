import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, h, nextTick, type Component } from 'vue';
import { present } from '../../../domain/present.ts';
import BaseMoneyField from './BaseMoneyField.vue';
import BaseNumberField from './BaseNumberField.vue';

vi.mock('../../../i18n/locale.ts', () => ({ intlLocale: () => 'fr-FR' }));
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }));

beforeEach(() => { document.body.innerHTML = ''; });

describe.each([
    ['BaseMoneyField', BaseMoneyField, { modelValue: 1250 }],
    ['BaseNumberField', BaseNumberField, { modelValue: 12 }],
    ['an exact BaseNumberField', BaseNumberField, { modelValue: 0.925, exact: true }],
])('%s under the wheel', (_name, Field, props) => {
    it.each([100, -100])('keeps its value and lets the page scroll (deltaY %i)', async (deltaY) => {
        const saved = vi.fn();
        const host = document.body.appendChild(document.createElement('div'));
        createApp(() => h(Field as Component, { ...props, 'onUpdate:modelValue': saved })).mount(host);
        await new Promise((resolve) => { setTimeout(resolve, 5); });
        const input = present(host.getElementsByTagName('input')[0]);
        input.focus();
        const shown = input.value;
        const wheel = new WheelEvent('wheel', { deltaY, bubbles: true, cancelable: true });
        input.dispatchEvent(wheel);
        await nextTick();

        expect(document.activeElement).toBe(input);
        expect(wheel.defaultPrevented).toBe(false);
        expect(input.value).toBe(shown);
        expect(saved).not.toHaveBeenCalled();
    });
});
