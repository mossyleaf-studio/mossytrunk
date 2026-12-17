import { onMounted, onUnmounted, watch, type Ref } from 'vue';

export function useFormDirty(dirty: Ref<boolean>, source: () => unknown) {
    let baseline = JSON.stringify(source());

    onMounted(() => {
        baseline = JSON.stringify(source());
    });
    watch(source, () => {
        dirty.value = JSON.stringify(source()) !== baseline;
    }, { deep: true });
    onUnmounted(() => {
        dirty.value = false;
    });

    const settle = () => {
        baseline = JSON.stringify(source());
        dirty.value = false;
    };

    return { settle };
}
