import { computed, toRef, toValue } from 'vue';
import { perLocale } from '../i18n/locale.js';

const collator = perLocale((locale) => new Intl.Collator(locale, { numeric: true, sensitivity: 'base' }));

const isMissing = (value) => value === null || value === undefined;

export function useSort(items, columns, initialKey, initialDirection = 'descending') {
    const key = toRef(initialKey);
    const direction = toRef(initialDirection);

    const sorted = computed(() => {
        const value = toValue(columns)[key.value];
        const factor = direction.value === 'ascending' ? 1 : -1;
        const { compare } = collator();
        return [...items.value].sort((a, b) => {
            const left = value(a);
            const right = value(b);
            if (isMissing(left) || isMissing(right)) return Number(isMissing(left)) - Number(isMissing(right));
            const order = typeof left === 'string' ? compare(left, right) : left - right;
            return order * factor;
        });
    });

    function sortBy(column) {
        if (key.value === column) {
            direction.value = direction.value === 'ascending' ? 'descending' : 'ascending';
            return;
        }
        key.value = column;
        direction.value = typeof toValue(columns)[column](items.value[0] ?? {}) === 'string' ? 'ascending' : 'descending';
    }

    const ariaSort = (column) => (key.value === column ? direction.value : 'none');

    return { sorted, sortKey: key, direction, sortBy, ariaSort };
}
