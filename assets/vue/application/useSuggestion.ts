import { ref, type Ref } from 'vue';
import { useDebouncedQuery } from './useDebouncedQuery.ts';

const DELAY = 250;

interface Suggested {
    before: string;
    suggestion: string | null;
}

export function useSuggestion<S>(target: Ref<string>, source: () => S, fetchSuggestion: (source: S) => Promise<string>, { follow = true }: { follow?: boolean } = {}) {
    const following = ref(follow);

    async function suggest(): Promise<Suggested> {
        const before = target.value;
        const suggestion = await fetchSuggestion(source()).catch((): null => null);
        return { before, suggestion };
    }

    function apply({ result }: { result: Suggested | null }) {
        if (!result) return;
        const { before, suggestion } = result;
        if (following.value && suggestion !== null && target.value === before) {
            target.value = suggestion;
        }
    }

    const { refresh, invalidate } = useDebouncedQuery(source, suggest, {
        delay: DELAY,
        immediate: follow,
        enabled: () => following.value,
        onSettled: apply,
    });

    function edited(value = target.value) {
        invalidate();
        following.value = value.trim() === '';
    }

    function reset(shouldFollow: boolean) {
        following.value = shouldFollow;
        if (shouldFollow) void refresh();
    }

    return { edited, reset };
}
