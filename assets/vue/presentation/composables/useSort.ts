import { computed, toRef, toValue, type MaybeRefOrGetter, type Ref } from 'vue';
import { perLocale } from '../../i18n/locale.ts';

export type Direction = 'ascending' | 'descending';
type Value = string | number | null | undefined;
type Columns<T> = Record<string, (item: T) => Value>;

const collator = perLocale((locale: string) => new Intl.Collator(locale, { numeric: true, sensitivity: 'base' }));

const isMissing = (value: Value): value is null | undefined => value === null || value === undefined;

export function useSort<T>(items: Ref<T[]>, columns: MaybeRefOrGetter<Columns<T>>, initialKey: string | Ref<string>, initialDirection: Direction | Ref<Direction> = 'descending') {
    const key = toRef(initialKey);
    const direction = toRef(initialDirection);

    const sorted = computed(() => {
        const value = toValue(columns)[key.value];
        const factor = direction.value === 'ascending' ? 1 : -1;
        const { compare } = collator();
        return [...items.value].sort((a, b) => {
            const left = value?.(a);
            const right = value?.(b);
            if (isMissing(left) || isMissing(right)) return Number(isMissing(left)) - Number(isMissing(right));
            const order = typeof left === 'string' ? compare(left, String(right)) : left - (right as number);
            return order * factor;
        });
    });

    function sortBy(column: string): void {
        if (key.value === column) {
            direction.value = direction.value === 'ascending' ? 'descending' : 'ascending';
            return;
        }
        key.value = column;
        direction.value = typeof toValue(columns)[column]?.(items.value[0] ?? ({} as T)) === 'string' ? 'ascending' : 'descending';
    }

    const ariaSort = (column: string): Direction | 'none' => (key.value === column ? direction.value : 'none');

    return { sorted, sortKey: key, direction, sortBy, ariaSort };
}
