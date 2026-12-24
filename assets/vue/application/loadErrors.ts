import { computed, type ComputedRef, type Ref } from 'vue';

export function firstError(...errors: Ref<Error | null>[]): ComputedRef<Error | null> {
    return computed(() => errors.find((error) => error.value !== null)?.value ?? null);
}
