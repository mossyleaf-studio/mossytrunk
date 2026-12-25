import { createApp, h, type Component } from 'vue';
import { afterEach, describe, expect, it } from 'vitest';
import FormActions from './FormActions.vue';
import FormRow from './FormRow.vue';
import MoneyAmount from './MoneyAmount.vue';

document.body.dataset['locale'] = 'fr';

afterEach(() => {
    document.body.innerHTML = '';
});

const rendered = (component: Component, props: Record<string, unknown>) => {
    const host = document.body.appendChild(document.createElement('div'));
    createApp({ render: () => h(component, props) }).mount(host);
    return host.firstElementChild;
};

describe('a shared component prop', () => {
    it('counts a bare boolean attribute as true', () => {
        expect(rendered(MoneyAmount, { cents: -500, signed: '' })?.classList.contains('money--negative')).toBe(true);
    });

    it('counts a boolean given undefined as false', () => {
        expect(rendered(FormActions, { sticky: undefined })?.classList.contains('form-actions--sticky')).toBe(false);
    });

    it('keeps its default when left out', () => {
        expect(rendered(FormRow, {})?.getAttribute('style')).toContain('minmax(0, 1fr) minmax(0, 1fr)');
    });
});
