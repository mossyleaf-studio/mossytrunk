import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { watchMotion } from './sharedMotion.ts';
import { find } from '../domHarness.ts';

let stop: () => void;

beforeEach(() => { stop = watchMotion(); });
afterEach(() => {
    stop();
    document.body.innerHTML = '';
});

const openMenu = () => {
    document.body.innerHTML = '<button id="opener">Actions</button><div class="popover" data-state="open" tabindex="-1"><button id="item">Modifier</button></div>';
    find('#opener').focus();
    find('#item').focus();
    return find('.popover');
};

const settled = () => new Promise((resolve) => setTimeout(resolve));

describe('a closing popover', () => {
    it('gives the focus back to what opened it at once, and takes nothing more', async () => {
        const popover = openMenu();

        popover.dataset['state'] = 'closed';
        await settled();

        expect(document.activeElement).toBe(find('#opener'));
        expect(popover.inert).toBe(true);
    });

    it('is usable again, focus back where it was, when reopened before it is gone', async () => {
        const popover = openMenu();
        popover.dataset['state'] = 'closed';
        await settled();

        popover.dataset['state'] = 'open';
        await settled();

        expect(popover.inert).toBe(false);
        expect(document.activeElement).toBe(find('#item'));
    });

    it('leaves the focus where it already went', async () => {
        const popover = openMenu();
        const other = document.body.appendChild(document.createElement('input'));
        other.focus();

        popover.dataset['state'] = 'closed';
        await settled();

        expect(document.activeElement).toBe(other);
    });
});
