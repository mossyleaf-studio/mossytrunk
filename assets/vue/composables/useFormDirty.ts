import { onMounted, onUnmounted, watch, type Ref } from 'vue';
import { injectModalReport, trackDirty } from './dirtyForms.ts';

export function useFormDirty(dirty: Ref<boolean>, source: () => unknown, { tracked = true } = {}) {
    const id = Symbol('form');
    const report = injectModalReport();
    const snapshot = () => JSON.stringify(source(), (_key, value) => value === undefined ? null : value);
    let baseline = snapshot();

    const mark = (value: boolean) => {
        dirty.value = value;
        if (!tracked) return;
        trackDirty(id, value);
        report?.(id, value);
    };

    watch(source, () => {
        mark(snapshot() !== baseline);
    }, { deep: true });
    onUnmounted(() => mark(false));

    const settle = () => {
        baseline = snapshot();
        mark(false);
    };
    onMounted(settle);

    return { settle };
}
