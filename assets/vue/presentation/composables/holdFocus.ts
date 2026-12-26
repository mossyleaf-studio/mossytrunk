import { nextTick } from 'vue';

const CONTROLS = ':is(a[href], button, input:not([type="hidden"]), select, textarea, [tabindex]):not([tabindex="-1"])';

const usable = (control: HTMLElement) =>
    !control.matches(':disabled') && !control.closest('[hidden], [inert], [aria-hidden="true"]') && control.checkVisibility?.() !== false;

function inView(control: HTMLElement) {
    const modal = control.closest<HTMLElement>('.modal__body');
    const frame = modal?.getBoundingClientRect() ?? { top: 0, bottom: window.innerHeight };
    const covered = parseFloat(getComputedStyle(modal ?? document.documentElement).scrollPaddingBottom) || 0;
    const box = control.getBoundingClientRect();
    return box.top >= frame.top && box.bottom <= frame.bottom - covered;
}

const controlsIn = (node: Element) => [...(node.matches(CONTROLS) ? [node as HTMLElement] : []), ...node.querySelectorAll<HTMLElement>(CONTROLS)];

const kindOf = (node: Element) => [...node.classList].find((name) => !name.includes('-leave-'));

const sortOf = (control: Element) => [control.tagName, control.className, control.getAttribute('aria-haspopup'), control.parentElement && kindOf(control.parentElement)].join(' ');

const isPeer = (one: Element, other: Element) => one.tagName === other.tagName && kindOf(one) === kindOf(other);

export function openerOf(active: Element | null): HTMLElement | null {
    if (!(active instanceof HTMLElement) || active === document.body) return null;
    const menu = active.closest('[role="menu"]');
    return (menu && document.getElementById(menu.getAttribute('aria-labelledby') ?? '')) || active;
}

export function holdFocus(element: HTMLElement) {
    const popIn = element.closest('[role="dialog"], [role="alertdialog"]');
    const path: { node: Element; block: Element; siblings: Element[]; position: number; inBlock: number; rank: number }[] = [];
    const sort = sortOf(element);
    const sameSort = (node: Element) => controlsIn(node).filter((control) => sortOf(control) === sort);
    for (let node: Element = element; node.parentElement && node !== document.body; node = node.parentElement) {
        const block = node.parentElement;
        path.push({ node, block, siblings: [...block.children], position: controlsIn(node).indexOf(element), inBlock: controlsIn(block).indexOf(element), rank: sameSort(node).indexOf(element) });
    }

    function giveBack(leaving?: EventTarget | null) {
        const active = document.activeElement;
        const left = (node: Node) => leaving instanceof Node && leaving.contains(node);
        const gone = (node: Element) => !node.isConnected || node.closest('[class*="-leave-active"]') !== null;
        if (active && active !== document.body && active !== popIn && !left(active) && !gone(active)) return;
        const focus = (control: HTMLElement) => control.focus({ preventScroll: true });
        let seenOnly = true;
        const open = (control: HTMLElement) => usable(control) && !gone(control) && control !== popIn && (!seenOnly || inView(control));
        const nearest = (controls: HTMLElement[], position: number) => {
            for (let distance = 0; distance < controls.length + position; distance += 1) {
                const found = [controls[position + distance], controls[position - distance]].find((control) => control && open(control));
                if (found) return found;
            }
            return controls.find(open);
        };
        if (element.isConnected && !gone(element) && !element.matches(':disabled')) {
            focus(element);
            return;
        }
        const removed = path.findLastIndex(({ node }) => gone(node));
        const from = path[Math.max(removed, 0)];
        if (!from) return;
        const { node: row, block, siblings, position, rank } = from;
        const at = siblings.indexOf(row);
        const before = siblings.slice(0, at).reverse();
        const peers = [...siblings.slice(at + 1), ...before].filter((sibling) => !gone(sibling) && isPeer(sibling, row));
        const places: (() => HTMLElement | undefined)[] = [
            () => {
                const stayed = before.find((sibling) => !gone(sibling));
                for (let next = stayed ? stayed.nextElementSibling : block.firstElementChild; next && !siblings.includes(next); next = next.nextElementSibling) {
                    const found = controlsIn(next).find(open);
                    if (found) return found;
                }
                return undefined;
            },
            ...peers.map((peer) => () => {
                const twin = sameSort(peer)[rank];
                return twin && open(twin) ? twin : nearest(controlsIn(peer), position);
            }),
            ...path.slice(Math.max(removed, 0)).map((level) => () => (level.block.isConnected ? nearest(controlsIn(level.block), level.inBlock) : undefined)),
        ];
        const first = () => {
            for (const place of places) {
                const found = place();
                if (found) return found;
            }
            return undefined;
        };
        let found = first();
        if (!found) {
            seenOnly = false;
            found = first();
        }
        if (found) focus(found);
    }

    return (leaving?: EventTarget | null) => {
        giveBack(leaving);
        void nextTick(() => giveBack());
    };
}

export function holdActive() {
    const active = typeof document === 'undefined' ? null : openerOf(document.activeElement);
    return active && holdFocus(active);
}

export const vKeepFocus = {
    beforeUnmount(root: HTMLElement, binding?: { value?: boolean }) {
        const active = document.activeElement;
        if (binding?.value !== false && active instanceof HTMLElement && root.contains(active)) {
            const restore = holdFocus(active);
            void nextTick(restore);
        }
    },
};
