import { ref } from 'vue';
import { withStatus, type EventDays, type EventDetail, type SalesTarget } from '../domain/event.ts';
import type { EventStatus } from '../domain/eventApplication.ts';
import type { EventReport } from '../domain/eventReport.ts';
import type { EventPreparation } from '../domain/planning.ts';
import { freshEvent, loadEvent, loadEventReport, loadSalesTarget, updateEvent } from '../infrastructure/api/events.ts';
import { loadEventPreparation } from '../infrastructure/api/planning.ts';
import { firstError } from './loadErrors.ts';

export function useEvent(eventId: string) {
    const event = ref<EventDetail | null>(null);
    const report = ref<EventReport | null>(null);
    const target = ref<SalesTarget | null>(null);
    const preparation = ref<EventPreparation | null>(null);
    const errors = { event: ref<Error | null>(null), report: ref<Error | null>(null), target: ref<Error | null>(null), preparation: ref<Error | null>(null) };
    const loadError = firstError(...Object.values(errors));

    async function loadPreparation() {
        if (event.value && event.value.timing !== 'past') await loadEventPreparation(eventId, preparation, errors.preparation);
    }

    async function loadSales() {
        if (event.value?.status !== 'confirmed') {
            report.value = null;
            target.value = null;
            return;
        }
        await Promise.all([loadEventReport(eventId, report, errors.report), loadSalesTarget(eventId, target, errors.target)]);
    }

    async function load() {
        await loadEvent(eventId, event, errors.event);
        await Promise.all([loadPreparation(), loadSales()]);
    }

    async function changeStatus(from: EventStatus, to: EventStatus, days?: EventDays) {
        const current = await freshEvent(eventId);
        if (current.status !== from) return false;
        await updateEvent(eventId, withStatus(current, to, days));
        return true;
    }

    return { event, report, target, preparation, loadError, load, update: updateEvent, changeStatus };
}
