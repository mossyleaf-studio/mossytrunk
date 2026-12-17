import { anyFormDirty } from './dirtyForms.ts';

export function installLeaveGuard(confirmLeave: () => boolean) {
    document.addEventListener('turbo:before-visit', (event) => {
        if (anyFormDirty() && !confirmLeave()) event.preventDefault();
    });
    window.addEventListener('beforeunload', (event) => {
        if (!anyFormDirty()) return;
        event.preventDefault();
        event.returnValue = '';
    });
}
