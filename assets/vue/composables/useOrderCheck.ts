import type { Ref } from 'vue';
import type { OrderCheckItem } from '../domain/order.ts';
import { useApi } from '../infrastructure/useApi.ts';

export function useOrderCheck(eventId: string) {
    const api = useApi();

    return {
        load: (target: Ref<OrderCheckItem[]>, failure: Ref<Error | null>) => api.load(`/api/events/${eventId}/orders-to-check`, target, failure),
        check: (orderId: string) => api.put(`/api/orders/${orderId}/check`),
        uncheck: (orderId: string) => api.del(`/api/orders/${orderId}/check`),
    };
}
