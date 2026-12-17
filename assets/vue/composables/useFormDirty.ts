import { onMounted, onUnmounted, watch, type Ref } from 'vue';
import { injectModalReport, trackDirty } from './dirtyForms.ts';

export function useFormDirty(dirty: Ref<boolean>, source: () => unknown, { tracked = true } = {}) {
    const id = Symbol('form');
    const report = injectModalReport();
    let baseline = JSON.stringify(source());

    const mark = (value: boolean) => {
        dirty.value = value;
        if (!tracked) return;
        trackDirty(id, value);
        report?.(id, value);
    };

    onMounted(() => {
        baseline = JSON.stringify(source());
    });
    watch(source, () => {
        mark(JSON.stringify(source()) !== baseline);
    }, { deep: true });
    onUnmounted(() => mark(false));

    const settle = () => {
        baseline = JSON.stringify(source());
        mark(false);
    };

    return { settle };
}
