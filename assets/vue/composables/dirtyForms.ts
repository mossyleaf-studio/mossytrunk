import { computed, inject, onUnmounted, provide, reactive, type ComputedRef, type InjectionKey } from 'vue';

type Report = (id: symbol, dirty: boolean) => void;

const dirtyIds = new Set<symbol>();
const modalKey: InjectionKey<Report> = Symbol('formModal');

export const anyFormDirty = () => dirtyIds.size > 0;

export const clearDirtyForms = () => dirtyIds.clear();

export function trackDirty(id: symbol, dirty: boolean) {
    if (dirty) dirtyIds.add(id);
    else dirtyIds.delete(id);
}

export function provideModalDirty(): ComputedRef<boolean> {
    const ids = reactive(new Set<symbol>());
    provide(modalKey, (id, dirty) => {
        if (dirty) ids.add(id);
        else ids.delete(id);
    });
    return computed(() => ids.size > 0);
}

export function useDirtyReport() {
    const id = Symbol('form');
    const report = inject(modalKey, null);
    const mark = (dirty: boolean) => {
        trackDirty(id, dirty);
        report?.(id, dirty);
    };
    onUnmounted(() => mark(false));
    return mark;
}
