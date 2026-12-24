import { nextTick } from 'vue';

const CONTROLS = 'a[href], button, input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])';

const usable = (control: HTMLElement) =>
    !control.matches(':disabled') && !control.closest('[hidden], [inert], [aria-hidden="true"]') && control.checkVisibility?.() !== false;

const controlsOf = (block: Element) => [...block.querySelectorAll<HTMLElement>(CONTROLS)];

export function openerOf(active: Element | null): HTMLElement | null {
    if (!(active instanceof HTMLElement) || active === document.body) return null;
    const menu = active.closest('[role="menu"]');
    return (menu && document.getElementById(menu.getAttribute('aria-labelledby') ?? '')) || active;
}

export function holdFocus(element: HTMLElement) {
    const blocks: [Element, number][] = [];
    for (let block = element.parentElement; block && block !== document.body; block = block.parentElement) {
        blocks.push([block, controlsOf(block).indexOf(element)]);
    }

    function neighbour() {
        for (const [block, position] of blocks) {
            const controls = block.isConnected ? controlsOf(block).filter(usable) : [];
            if (controls.length > 0) return controls[Math.min(Math.max(position, 0), controls.length - 1)];
        }
        return null;
    }

    function giveBack(leaving?: EventTarget | null) {
        const active = document.activeElement;
        if (active && active !== document.body && !(leaving instanceof Node && leaving.contains(active))) return;
        (element.isConnected && !element.matches(':disabled') ? element : neighbour())?.focus();
    }

    return (leaving?: EventTarget | null) => {
        giveBack(leaving);
        void nextTick(() => giveBack());
    };
}

export const vKeepFocus = {
    beforeUnmount(root: HTMLElement) {
        const active = document.activeElement;
        if (active instanceof HTMLElement && root.contains(active)) {
            const restore = holdFocus(active);
            void nextTick(restore);
        }
    },
};
