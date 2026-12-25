import { onMounted, onUnmounted, watch, type Ref } from 'vue';
import { useDirtyReport } from '../../application/dirtyForms.ts';

export function useFormDirty(dirty: Ref<boolean>, source: () => unknown, { tracked = true } = {}) {
    const report = useDirtyReport();
    const snapshot = () => JSON.stringify(source(), (_key, value) => value === undefined ? null : value);
    let baseline = snapshot();

    const mark = (value: boolean) => {
        dirty.value = value;
        if (tracked) report(value);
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
