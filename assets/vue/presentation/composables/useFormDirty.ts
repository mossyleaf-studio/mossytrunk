import { onMounted, onUnmounted, watch, type Ref } from 'vue';
import { useDirtyReport } from '../../application/dirtyForms.ts';

export function useFormDirty(dirty: Ref<boolean>, source: () => unknown, { tracked = true } = {}) {
    const report = useDirtyReport();
    const serialize = (state: unknown) => JSON.stringify(state, (_key, value: unknown) => value === undefined ? null : value);
    const snapshot = () => serialize(source());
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

    const rebase = <T>(change: (saved: T) => void) => {
        const saved = JSON.parse(baseline) as T;
        change(saved);
        baseline = serialize(saved);
    };

    return { settle, rebase };
}
