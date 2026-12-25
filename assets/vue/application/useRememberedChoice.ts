import { ref, watch, type Ref } from 'vue';
import { readStored, writeStored } from '../infrastructure/storage.ts';

export function useRememberedChoice<T>(key: string, fallback: T): Ref<T> {
    const choice = ref(readStored('localStorage', key, fallback)) as Ref<T>;
    watch(choice, (value) => writeStored('localStorage', key, value));
    return choice;
}
