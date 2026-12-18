import { beforeEach, describe, expect, it, vi, type Mock } from 'vitest';
import { installCommitBeforeClick } from './commitBeforeClick.ts';

installCommitBeforeClick();

const press = (target: Element, detail = 1) => {
    const down = new MouseEvent('mousedown', { bubbles: true, cancelable: true });
    target.dispatchEvent(down);
    const click = new MouseEvent('click', { bubbles: true, cancelable: true, detail });
    target.dispatchEvent(click);
    return down.defaultPrevented;
};

describe('commit before click', () => {
    let field: HTMLInputElement;
    let button: HTMLButtonElement;
    let committed: Mock<() => void>;
    let clicked: Mock<() => void>;

    beforeEach(() => {
        document.body.innerHTML = '<input role="spinbutton"><input type="text" id="text"><button>Save</button><button disabled>Off</button><a href="/x">Go</a><select></select>';
        field = document.querySelector('[role=spinbutton]') as HTMLInputElement;
        button = document.querySelector('button') as HTMLButtonElement;
        committed = vi.fn();
        clicked = vi.fn(() => expect(committed).toHaveBeenCalled());
        field.addEventListener('blur', committed);
        button.addEventListener('click', clicked);
        field.focus();
    });

    it('keeps focus on mousedown and blurs the field before the button handler runs', () => {
        expect(press(button)).toBe(true);
        expect(clicked).toHaveBeenCalledTimes(1);
        expect(document.activeElement).toBe(button);
    });

    it('does the same for a link', () => {
        expect(press(document.querySelector('a') as Element)).toBe(true);
        expect(committed).toHaveBeenCalledTimes(1);
    });

    it('leaves a disabled button, a select and the page alone', () => {
        expect(press(document.querySelector('button[disabled]') as Element)).toBe(false);
        expect(press(document.querySelector('select') as Element)).toBe(false);
        expect(press(document.body)).toBe(false);
        expect(committed).not.toHaveBeenCalled();
    });

    it('keeps focus in the field on a keyboard click (detail 0)', () => {
        press(document.querySelector('a') as Element, 0);
        expect(committed).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(field);
    });

    it('leaves a click alone while another input is focused', () => {
        (document.getElementById('text') as HTMLInputElement).focus();
        expect(press(button)).toBe(false);
        expect(clicked).toHaveBeenCalledTimes(1);
    });
});
