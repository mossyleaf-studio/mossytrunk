import { computed, ref } from 'vue';
import { sameVariant } from '../domain/variantLabel.ts';
import { compose, partsOf, split } from '../domain/variantLabel.ts';

const within = (list: string[], label: string): boolean => list.some((other) => sameVariant(other, label));

export function useCombinations() {
    const formats = ref<string[]>([]);
    const options = ref<string[]>([]);
    const extras = ref<string[]>([]);
    const unticked = ref<string[]>([]);

    const candidates = computed((): string[] => {
        if (formats.value.length === 0) return options.value;
        if (options.value.length === 0) return formats.value;
        return formats.value.flatMap((format) => options.value.map((option) => compose(format, option)));
    });
    const choices = computed((): string[] => [
        ...candidates.value,
        ...extras.value.filter((label) => {
            const [format, option] = split(label, formats.value);
            return !within(candidates.value, label) && (format === null || within(formats.value, format)) && (option === null || within(options.value, option));
        }),
    ]);
    const labels = computed({
        get: () => choices.value.filter((choice) => !within(unticked.value, choice)),
        set: (picked: string[]) => {
            unticked.value = choices.value.filter((choice) => !within(picked, choice));
        },
    });
    const combined = computed(() => formats.value.length > 0 && options.value.length > 0);

    function reset(held: string[], known: string[], declared: string[] = []) {
        const rank = (format: string) => known.findIndex((other) => sameVariant(other, format));
        formats.value = partsOf(held, known, 0).sort((a, b) => rank(a) - rank(b));
        const heldOptions = partsOf(held, known, 1);
        options.value = formats.value.length > 0 ? [...heldOptions, ...declared.filter((option) => !within(heldOptions, option))] : heldOptions;
        extras.value = formats.value.length > 0 && options.value.length > 0 ? [...held] : [];
        unticked.value = [];
        unticked.value = choices.value.filter((choice) => !within(held, choice));
    }

    return { formats, options, labels, choices, combined, reset };
}
