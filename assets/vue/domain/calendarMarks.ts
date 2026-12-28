import { readingOf } from './eventCalendar.ts';
import type { UnconfirmedEvent } from './eventApplication.ts';
import { addDays } from './days.ts';

const SOON_DAYS = 14;

export type Tone = 'danger' | 'accent' | 'warning' | 'muted';

export function toneOf(event: UnconfirmedEvent, today: string): Tone {
    if (event.status !== 'to_apply') return 'muted';
    const reading = readingOf(event, today);
    if (reading.kind === 'daysLeft') return reading.days <= SOON_DAYS ? 'danger' : 'accent';
    if (reading.kind === 'untilEvent') return 'accent';

    return reading.kind === 'openUnknown' || reading.kind === 'unknown' ? 'warning' : 'muted';
}

const FADE_DAYS = 45;

export type Shape = 'application' | 'until' | 'opening' | 'closing' | 'untilFaded';

export interface DrawnApplication {
    shape: Shape;
    from: string;
    to: string;
    day: string | null;
}

const latest = (a: string, b: string) => (a > b ? a : b);

export function drawnApplication(event: UnconfirmedEvent): DrawnApplication | null {
    const { opensOn, closesOn, startDate } = event;
    const eve = addDays(startDate, -1);
    if (event.closing === 'until_event') {
        return opensOn === null
            ? { shape: 'untilFaded', from: addDays(eve, -FADE_DAYS), to: eve, day: null }
            : { shape: 'until', from: opensOn, to: latest(opensOn, eve), day: null };
    }
    if (closesOn !== null) {
        return opensOn === null
            ? { shape: 'closing', from: addDays(closesOn, -FADE_DAYS), to: closesOn, day: closesOn }
            : { shape: 'application', from: opensOn, to: latest(opensOn, closesOn), day: closesOn };
    }
    if (opensOn === null) return null;
    const faded = addDays(opensOn, FADE_DAYS);

    return { shape: 'opening', from: opensOn, to: latest(opensOn, faded < eve ? faded : eve), day: opensOn };
}
