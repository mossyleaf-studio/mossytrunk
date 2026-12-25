import { reactive } from 'vue';
import type { ErrorLink } from '../infrastructure/http.ts';

export type { ErrorLink };

type ToastType = 'success' | 'error' | 'warning' | 'info';

interface ToastItem {
    id: number;
    type: ToastType;
    message: string;
    link: ErrorLink | undefined;
    action: { run: () => void } | null;
    duration: number;
}

const state = reactive<{ toasts: ToastItem[] }>({ toasts: [] });
let nextId = 1;

const DURATION: Record<ToastType, number> = { success: 3500, error: Infinity, warning: 7000, info: 4000 };
const DURATION_WITH_ACTION = 7000;

function push(type: ToastType, message: string, link?: ErrorLink, undo?: () => void): void {
    const action = undo ? { run: undo } : null;
    state.toasts.push({ id: nextId++, type, message, link, action, duration: action ? DURATION_WITH_ACTION : DURATION[type] });
}

function dismiss(id: number): void {
    const index = state.toasts.findIndex((toast) => toast.id === id);
    if (index !== -1) {
        state.toasts.splice(index, 1);
    }
}

async function attempt(action: () => Promise<unknown> | unknown, successMessage = ''): Promise<boolean> {
    try {
        await action();
        if (successMessage) push('success', successMessage);
        return true;
    } catch (caught) {
        const error = caught as { message: string; link?: ErrorLink };
        push('error', error.message, error.link);
        return false;
    }
}

export function resetToastsForTests(): void {
    state.toasts.splice(0);
    nextId = 1;
}

export function useToast() {
    return {
        toasts: state.toasts,
        success: (message: string, { undo }: { undo?: () => void } = {}) => push('success', message, undefined, undo),
        error: (message: string, link?: ErrorLink) => push('error', message, link),
        warning: (message: string) => push('warning', message),
        info: (message: string) => push('info', message),
        attempt,
        dismiss,
    };
}
