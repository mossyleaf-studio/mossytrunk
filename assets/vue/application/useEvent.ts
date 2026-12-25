import { ref } from 'vue';
import type { EventDetail, SalesTarget } from '../domain/event.ts';
import type { EventReport } from '../domain/eventReport.ts';
import type { EventPreparation } from '../domain/planning.ts';
import { loadEvent, loadEventReport, loadSalesTarget, updateEvent } from '../infrastructure/api/events.ts';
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

    async function load() {
        await Promise.all([
            loadEvent(eventId, event, errors.event).then(loadPreparation),
            loadEventReport(eventId, report, errors.report),
            loadSalesTarget(eventId, target, errors.target),
        ]);
    }

    return { event, report, target, preparation, loadError, load, update: updateEvent };
}
