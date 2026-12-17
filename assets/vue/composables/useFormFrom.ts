import { computed, onUnmounted, reactive, ref, watch } from 'vue';
import { trackDirty } from './dirtyForms.ts';

export function useFormFrom<Source, Form extends object>(source: () => Source, read: (source: Source) => Form) {
    const initial = read(source());
    const form = reactive(initial) as Form;
    const baseline = ref(JSON.stringify(initial));
    const dirty = computed(() => JSON.stringify(form) !== baseline.value);

    const id = Symbol('form');
    watch(dirty, (value) => trackDirty(id, value));
    onUnmounted(() => trackDirty(id, false));

    watch(source, (next) => {
        const fresh = read(next);
        if (!dirty.value) Object.assign(form, fresh);
        baseline.value = JSON.stringify(fresh);
    });

    const settle = () => {
        baseline.value = JSON.stringify(form);
    };

    return { form, dirty, settle };
}
