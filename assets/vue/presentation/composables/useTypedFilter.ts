import { ref } from 'vue';
import { useFilter } from 'reka-ui';

export function useTypedFilter() {
    const open = ref(false);
    const term = ref('');
    const { contains } = useFilter({ sensitivity: 'base' });

    function clear() {
        term.value = '';
    }

    function setOpen(value: boolean) {
        open.value = value;
        if (value) clear();
    }

    function type({ target }: Event) {
        if (target instanceof HTMLInputElement) term.value = target.value;
    }

    const matches = (text: string) => contains(text, term.value);

    return { open, setOpen, type, clear, matches };
}
