import type { Ref } from 'vue';
import type { DonationPayload, EventDetail, EventPayload, EventSummary, ExpensePayload, SalesTarget } from '../../domain/event.ts';
import type { UnconfirmedEvent } from '../../domain/eventApplication.ts';
import type { EventReport } from '../../domain/eventReport.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/events';

export const loadEvents = (target: Ref<EventSummary[]>, failure: Ref<Error | null>) => api.load(url, target, failure);
export const loadUnconfirmedEvents = (target: Ref<UnconfirmedEvent[]>, failure: Ref<Error | null>) => api.load(`${url}/unconfirmed`, target, failure);
export const loadCalendarEvents = (target: Ref<UnconfirmedEvent[] | null>, failure: Ref<Error | null>) => api.load(`${url}/calendar`, target, failure);
export const loadEvent = (id: string, target: Ref<EventDetail | null>, failure: Ref<Error | null>) => api.load(`${url}/${id}`, target, failure);
export const freshEvent = (id: string) => api.get<EventDetail>(`${url}/${id}`);
export const loadEventReport = (id: string, target: Ref<EventReport | null>, failure: Ref<Error | null>) => api.load(`${url}/${id}/report`, target, failure);
export const loadSalesTarget = (id: string, target: Ref<SalesTarget | null>, failure: Ref<Error | null>) => api.load(`${url}/${id}/target`, target, failure);
export const createEvent = (payload: EventPayload) => api.post(url, payload);
export const updateEvent = (id: string, payload: EventPayload) => api.put(`${url}/${id}`, payload);
export const addExpense = (eventId: string, payload: ExpensePayload) => api.post(`${url}/${eventId}/expenses`, payload);
export const reviseExpense = (eventId: string, expenseId: string, payload: ExpensePayload) => api.put(`${url}/${eventId}/expenses/${expenseId}`, payload);
export const removeExpense = (eventId: string, expenseId: string) => api.del(`${url}/${eventId}/expenses/${expenseId}`);
export const receiveDonation = (eventId: string, payload: DonationPayload) => api.post(`${url}/${eventId}/donations`, payload);
export const removeDonation = (eventId: string, donationId: string) => api.del(`${url}/${eventId}/donations/${donationId}`);
