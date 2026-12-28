import { listUrl, takeQuery } from '../../application/useQueryState.ts';

export function useEventsViews() {
    return {
        askedNew: takeQuery('new') !== null,
        views: [
            { view: 'list', href: listUrl('/events'), label: 'events.calendar.list' },
            { view: 'calendar', href: listUrl('/events/calendar'), label: 'events.calendar.title' },
        ] as const,
    };
}
