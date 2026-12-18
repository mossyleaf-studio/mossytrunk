import { reactive } from 'vue';

const state = reactive({ toasts: [] });
let nextId = 1;

const DURATION = { success: 3500, error: Infinity, warning: 7000, info: 4000 };
const DURATION_WITH_ACTION = 7000;

function push(type, message, link, undo) {
    const action = undo ? { run: undo } : null;
    state.toasts.push({ id: nextId++, type, message, link, action, duration: action ? DURATION_WITH_ACTION : DURATION[type] });
}

function dismiss(id) {
    const index = state.toasts.findIndex((toast) => toast.id === id);
    if (index !== -1) {
        state.toasts.splice(index, 1);
    }
}

async function attempt(action, successMessage = null) {
    try {
        await action();
        if (successMessage) push('success', successMessage);
        return true;
    } catch (error) {
        push('error', error.message, error.link);
        return false;
    }
}

export function resetToastsForTests() {
    state.toasts.splice(0);
    nextId = 1;
}

export function useToast() {
    return {
        toasts: state.toasts,
        success: (message, { undo } = {}) => push('success', message, undefined, undo),
        error: (message, link) => push('error', message, link),
        warning: (message) => push('warning', message),
        info: (message) => push('info', message),
        attempt,
        dismiss,
    };
}
