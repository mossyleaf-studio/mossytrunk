import { computed, ref } from 'vue';

export function useModalTarget<T>() {
    const target = ref<T | null>(null);
    const open = computed({
        get: () => target.value !== null,
        set: (isOpen: boolean) => { if (!isOpen) target.value = null; },
    });
    return { target, open };
}
