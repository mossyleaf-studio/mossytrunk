import { anyFormDirty } from './dirtyForms.ts';

const position = () => {
    const state: { turbo?: { restorationIndex?: number } } | null = history.state;
    return state?.turbo?.restorationIndex ?? 0;
};

export function installLeaveGuard(confirmLeave: () => boolean) {
    let current = position();
    let reverting = false;

    document.addEventListener('turbo:load', () => {
        current = position();
    });
    document.addEventListener('turbo:before-visit', (event) => {
        if (anyFormDirty() && !confirmLeave()) event.preventDefault();
    });
    window.addEventListener('popstate', (event) => {
        if (reverting) {
            reverting = false;
            event.stopImmediatePropagation();
            return;
        }
        if (anyFormDirty() && !confirmLeave()) {
            event.stopImmediatePropagation();
            reverting = true;
            history.go(current - position() || 1);
            return;
        }
        current = position();
    }, true);
    window.addEventListener('beforeunload', (event) => {
        if (!anyFormDirty()) return;
        event.preventDefault();
        event.returnValue = '';
    });
}
