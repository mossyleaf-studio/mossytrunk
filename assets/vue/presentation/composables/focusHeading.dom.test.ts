import { afterEach, describe, expect, it } from 'vitest';
import { focusHeading } from './focusHeading.ts';

afterEach(() => { document.body.innerHTML = ''; });

describe('focusHeading', () => {
    it('focuses the first heading asked for that is on the page, else the next one', () => {
        document.body.innerHTML = '<h1>Foire</h1><h2>Préparation</h2>';

        focusHeading('h2', 'h1');
        expect(document.activeElement?.textContent).toBe('Préparation');
        expect(document.activeElement?.getAttribute('tabindex')).toBe('-1');

        document.querySelector('h2')?.remove();
        focusHeading('h2', 'h1');
        expect(document.activeElement?.textContent).toBe('Foire');
    });

    it('does nothing when no heading is there', () => {
        focusHeading('h1');
        expect(document.activeElement).toBe(document.body);
    });
});
