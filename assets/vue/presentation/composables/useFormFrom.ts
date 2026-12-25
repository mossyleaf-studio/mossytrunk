import { computed, reactive, ref, watch } from 'vue';
import { useDirtyReport } from '../../application/dirtyForms.ts';

export function useFormFrom<Source, Form extends object>(source: () => Source, read: (source: Source) => Form, typing: () => boolean = () => false) {
    const initial = read(source());
    const form = reactive(initial) as Form;
    const baseline = ref(JSON.stringify(initial));
    const dirty = computed(() => JSON.stringify(form) !== baseline.value);

    watch(dirty, useDirtyReport());

    watch(source, (next) => {
        const fresh = read(next);
        if (!dirty.value && !typing()) Object.assign(form, fresh);
        baseline.value = JSON.stringify(fresh);
    });

    const settle = () => {
        baseline.value = JSON.stringify(form);
    };

    return { form, dirty, settle };
}
