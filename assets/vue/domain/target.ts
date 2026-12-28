import type { Release } from './planning.ts';

export type TargetMoment = 'day' | 'event';

export function targetOf(source?: Pick<Release, 'day' | 'event'> | null): { moment: TargetMoment; day: string; eventId: string } {
    return {
        moment: source?.event ? 'event' : 'day',
        day: source && !source.event ? source.day : '',
        eventId: source?.event?.id ?? '',
    };
}

export const targetPayload = (moment: TargetMoment, day: string, eventId: string) => ({
    day: moment === 'day' ? day || null : null,
    eventId: moment === 'event' ? eventId || null : null,
});
