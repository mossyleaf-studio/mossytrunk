import { onScopeDispose, ref, watch, type WatchSource } from 'vue';

interface Options<T> {
    delay: number;
    deep?: boolean;
    immediate?: boolean;
    enabled?: () => boolean;
    initial?: T | null;
    onSettled?: (outcome: { result: T | null; error: Error | null }) => void;
}

export function useDebouncedQuery<T>(source: WatchSource | (WatchSource | object)[], fetcher: () => Promise<T | null> | T | null, { delay, deep = false, immediate = false, enabled = () => true, initial = null, onSettled = () => {} }: Options<T>) {
    const result = ref<T | null>(initial);
    const error = ref<Error | null>(null);
    let timer: ReturnType<typeof setTimeout> | undefined;
    let latest = 0;

    function settle(call: number, value: T | null, failure: Error | null): void {
        if (call !== latest) return;
        result.value = value;
        error.value = failure;
        onSettled({ result: value, error: failure });
    }

    async function refresh(): Promise<void> {
        const call = ++latest;
        let value: T | null = null;
        let failure: Error | null = null;
        try {
            value = await fetcher();
        } catch (caught) {
            failure = caught as Error;
        }
        settle(call, value, failure);
    }

    function invalidate(): void {
        latest++;
    }

    watch(source, () => {
        clearTimeout(timer);
        if (enabled()) timer = setTimeout(refresh, delay);
    }, { deep, immediate });

    onScopeDispose(() => clearTimeout(timer));

    return { result, error, refresh, invalidate };
}
