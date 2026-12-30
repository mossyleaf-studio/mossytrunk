import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, h, nextTick, ref, type Component } from 'vue';
import { present } from '../../../domain/present.ts';
import BaseMoneyField from './BaseMoneyField.vue';
import BaseNumberField from './BaseNumberField.vue';

vi.mock('../../../i18n/locale.ts', () => ({ intlLocale: () => 'en-GB' }));
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }));

beforeEach(() => { document.body.innerHTML = ''; });

describe.each([
    ['BaseMoneyField', BaseMoneyField, 1250],
    ['BaseNumberField', BaseNumberField, 12],
])('%s ignores mouse wheel changes while focused', (_name: string, Field: Component, initialValue: number) => {
    it('leaves the value unchanged and does not prevent default scrolling', async () => {
        const value = ref(initialValue);
        const host = document.body.appendChild(document.createElement('div'));
        createApp(() => h(Field, {
            modelValue: value.value,
            'onUpdate:modelValue': (next: number) => { value.value = next; },
        })).mount(host);
        await new Promise((resolve) => { setTimeout(resolve, 5); });

        const input = present(host.getElementsByTagName('input')[0]);
        input.focus();

        const wheel = new WheelEvent('wheel', { deltaY: -100, bubbles: true, cancelable: true });
        input.dispatchEvent(wheel);
        await nextTick();

        expect(wheel.defaultPrevented).toBe(false);
        expect(value.value).toBe(initialValue);
    });
});
