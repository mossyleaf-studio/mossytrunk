import { ref } from 'vue';
import { useFilter } from 'reka-ui';

export function useTypedFilter(closedText: () => string) {
    const open = ref(false);
    const opening = ref(0);
    const term = ref('');
    const search = ref('');
    const { contains } = useFilter({ sensitivity: 'base' });

    function clear() {
        term.value = '';
    }

    function setOpen(value: boolean) {
        if (value && !open.value) opening.value += 1;
        open.value = value;
        if (value) clear();
        else search.value = closedText();
    }

    function type({ target }: Event) {
        if (target instanceof HTMLInputElement) term.value = target.value;
    }

    const matches = (text: string) => contains(text, term.value);

    return { open, opening, search, setOpen, type, clear, matches };
}
