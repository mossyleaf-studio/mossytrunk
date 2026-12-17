import { useApi } from './useApi.ts';

export function useOrderCheck(eventId) {
    const api = useApi();

    return {
        load: (target, failure) => api.load(`/api/events/${eventId}/orders-to-check`, target, failure),
        check: (orderId) => api.put(`/api/orders/${orderId}/check`),
        uncheck: (orderId) => api.del(`/api/orders/${orderId}/check`),
    };
}
