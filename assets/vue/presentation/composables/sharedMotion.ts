const SLIDES = 'segmented__item--slides';

const isChosen = (state: string | null | undefined) => state === 'on' || state === 'checked';

const ACROSS_PAGES = '[data-slide-across] [aria-current="page"]';

interface Background {
    start: number;
    width: number;
}

let leftBehind: Background | null = null;

function backgroundOf(item: HTMLElement): Background | null {
    if (!item.offsetWidth) return null;
    const { a: scale, e: shift } = new DOMMatrixReadOnly(getComputedStyle(item, '::before').transform);

    return { start: item.offsetLeft + item.clientLeft + shift, width: item.clientWidth * scale };
}

function slideBackground({ start, width }: Background, to: HTMLElement) {
    if (!to.offsetWidth) return;
    to.style.setProperty('--slide-x', `${start - to.offsetLeft - to.clientLeft}px`);
    to.style.setProperty('--slide-scale', String(width / to.clientWidth));
    to.classList.add(SLIDES);
    to.addEventListener('animationend', () => to.classList.remove(SLIDES), { once: true });
}

function leaveBackground() {
    const item = document.querySelector<HTMLElement>(ACROSS_PAGES);
    leftBehind = item ? backgroundOf(item) : null;
}

export function slideFromLeftPage(to: HTMLElement) {
    if (leftBehind) slideBackground(leftBehind, to);
    leftBehind = null;
}

export function watchMotion() {
    const openers = new WeakMap<Element, HTMLElement>();
    const left = new WeakMap<Element, Element>();

    function rememberOpener({ target, relatedTarget }: FocusEvent) {
        const popover = relatedTarget instanceof Element ? relatedTarget.closest('.popover') : null;
        if (popover && target instanceof HTMLElement && !popover.contains(target) && !openers.has(popover)) openers.set(popover, target);
    }

    function close(popover: HTMLElement) {
        const active = document.activeElement;
        if (active && popover.contains(active)) {
            left.set(popover, active);
            openers.get(popover)?.focus({ preventScroll: true });
        }
        popover.inert = true;
    }

    function reopen(popover: HTMLElement) {
        popover.inert = false;
        const back = left.get(popover);
        if (!back) return;
        left.delete(popover);
        const target = back instanceof HTMLElement && popover.contains(back) ? back : popover;
        target.focus({ preventScroll: true });
    }

    function endLeaving({ key }: KeyboardEvent) {
        if (key !== 'Escape') return;
        document.querySelectorAll('.popover[inert]').forEach((popover) => popover.dispatchEvent(new AnimationEvent('animationend', { animationName: 'popover-leave' })));
    }

    const observer = new MutationObserver((records) => {
        for (const { target, oldValue } of records) {
            if (!(target instanceof HTMLElement)) continue;
            const state = target.dataset['state'];
            if (target.matches('.popover')) {
                if (state === 'closed') close(target);
                else if (target.inert) reopen(target);
            } else if (target.matches('.segmented__item') && isChosen(state) && !isChosen(oldValue)) {
                const from = records.find((record) => record.target !== target && record.target.parentElement === target.parentElement && isChosen(record.oldValue))?.target;
                const left = from instanceof HTMLElement ? backgroundOf(from) : null;
                if (from instanceof HTMLElement && left) {
                    from.classList.remove(SLIDES);
                    slideBackground(left, target);
                }
            }
        }
    });
    observer.observe(document.documentElement, { subtree: true, attributeFilter: ['data-state'], attributeOldValue: true });
    document.addEventListener('focusout', rememberOpener, true);
    document.addEventListener('turbo:before-render', leaveBackground);
    window.addEventListener('keydown', endLeaving, true);

    return () => {
        observer.disconnect();
        document.removeEventListener('focusout', rememberOpener, true);
        document.removeEventListener('turbo:before-render', leaveBackground);
        window.removeEventListener('keydown', endLeaving, true);
    };
}
