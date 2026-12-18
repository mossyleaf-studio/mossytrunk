import type { Ref } from 'vue';
import { useApi } from './useApi.ts';

export function useOrderCheck(eventId: string) {
    const api = useApi();

    return {
        load: (target: Ref, failure: Ref<Error | null>) => api.load(`/api/events/${eventId}/orders-to-check`, target, failure),
        check: (orderId: string) => api.put(`/api/orders/${orderId}/check`),
        uncheck: (orderId: string) => api.del(`/api/orders/${orderId}/check`),
    };
}
