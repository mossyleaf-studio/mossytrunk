import { isFields } from '../infrastructure/payloadGuards.ts';
import { anyFormDirty } from './dirtyForms.ts';

const position = () => {
    const state: unknown = history.state;
    const turbo = isFields(state) ? state['turbo'] : null;
    const index = isFields(turbo) ? turbo['restorationIndex'] : null;
    return typeof index === 'number' ? index : 0;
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
