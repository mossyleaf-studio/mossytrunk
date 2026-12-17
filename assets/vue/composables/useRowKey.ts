import { toRaw } from 'vue';

const keys = new WeakMap<object, number>();
let lastKey = 0;

export const rowKey = (row: object): number => {
    const raw = toRaw(row);
    if (!keys.has(raw)) keys.set(raw, ++lastKey);
    return keys.get(raw) as number;
};
