import { t } from '../../../i18n/index.ts';
import { capitalize, formatDate, formatDayMonth, formatDayRange, formatMonthName, formatNearDay, fromToday } from '../../../i18n/useDate.ts';
import { eventDates, priorityText } from './eventTexts.ts';
import { overlapsOf, readingOf, type Period, type Reading } from '../../../domain/eventCalendar.ts';
import { drawnApplication, toneOf, type Shape } from '../../../domain/calendarMarks.ts';
import { placeTexts, type Side, type TextPlace, type TextWanted } from '../../../domain/calendarTexts.ts';
import { daysBetween } from '../../../domain/days.ts';
import type { UnconfirmedEvent } from '../../../domain/eventApplication.ts';

export interface CalendarMark {
    kind: Shape | 'confirmed' | 'days' | 'approximate';
    grey: boolean;
    from: number;
    span: number;
    shown: boolean;
    label: string;
    stop?: number;
}

export interface CalendarText extends TextPlace {
    key: string;
    text: string;
    shown: boolean;
    grey: boolean;
}

function mark(period: Period, kind: CalendarMark['kind'], from: string, to: string, label: string, grey = false): CalendarMark {
    const first = daysBetween(period.start, from);
    const span = daysBetween(from, to) + 1;

    return { kind, grey, from: first, span, shown: first < period.days && first + span > 0, label };
}

function applicationLabel(event: UnconfirmedEvent) {
    const opening = event.opensOn ? t('events.calendar.opening', { day: formatDate(event.opensOn) }) : t('events.calendar.openingUnknown');
    let closing = t('events.calendar.closingUnknown');
    if (event.closing === 'until_event') closing = t('events.calendar.untilEvent');
    else if (event.closesOn) closing = t('events.calendar.closing', { day: formatDate(event.closesOn) });

    return t('events.calendar.applicationMark', { name: event.name, opening, closing });
}

const MARK_MIN_DAYS = 6;

const within = (period: Period, day: string) => day >= period.start && day <= period.end;

function marksOf(event: UnconfirmedEvent, period: Period): CalendarMark[] {
    const application = drawnApplication(event);
    const kind = event.approximate ? 'approximate' : event.status === 'confirmed' ? 'confirmed' : 'days';
    const days = mark(period, kind, event.startDate, event.endDate, t('events.calendar.eventMark', { name: event.name, dates: eventDates(event) }));
    if (application === null) return [days];
    const bar = mark(period, application.shape, application.from, application.to, applicationLabel(event), event.status !== 'to_apply');
    const faded = application.shape === 'opening' || application.shape === 'closing';
    if (faded && application.day !== null && !within(period, application.day)) bar.shown = false;
    if (application.shape === 'untilFaded' && !within(period, event.startDate)) bar.shown = false;
    if (days.shown && bar.from < days.from) bar.stop = days.from;

    return [bar, days];
}

function textsOf(event: UnconfirmedEvent, marks: CalendarMark[], period: Period): CalendarText[] {
    const inside = (day: number) => Math.max(0, Math.min(period.days, day));
    const spans = marks.map((each) => {
        const from = Math.min(inside(each.from), period.days - MARK_MIN_DAYS);

        return { from, to: Math.max(inside(each.from + each.span), from + MARK_MIN_DAYS) };
    });
    const application = drawnApplication(event);
    const wanted: (TextWanted & { key: string; shown: boolean; grey: boolean; home: number })[] = [];
    const days = marks.at(-1);
    const daysSpan = spans.at(-1);
    if (days && daysSpan) {
        const text = event.approximate ? formatMonthName(event.startDate) : formatDayRange(event.startDate, event.endDate);
        wanted.push({ key: 'days', grey: false, text, shown: days.shown, home: days.from + days.span, ...daysSpan, sides: ['right', 'left', 'above', 'below'] });
    }
    const [barSpan] = spans;
    const [bar] = marks;
    if (application?.day && barSpan && daysSpan && bar) {
        const opening = application.shape === 'opening';
        const edge = opening ? barSpan.from : Math.min(barSpan.to, daysSpan.from);
        const sides: Side[] = opening ? ['left', 'above', 'below'] : ['right', 'above', 'below'];
        const home = opening ? bar.from : bar.from + bar.span;
        wanted.push({ key: 'application', grey: bar.grey, text: formatDayMonth(application.day), shown: within(period, application.day), home, from: edge, to: edge, sides });
    }
    const shown = wanted.filter((each) => each.shown);
    const places = placeTexts(spans.filter((_, index) => marks[index]?.shown), shown, period.days);

    return wanted.map((each) => ({ key: each.key, text: each.text, shown: each.shown, grey: each.grey, ...(places[shown.indexOf(each)] ?? { side: 'right', at: each.home, end: false }) }));
}

function readingText(reading: Reading, today: string): string {
    if (reading.kind === 'none') return '';
    if (reading.kind === 'sent') return t('events.calendar.reading.sent', { day: formatNearDay(reading.day, today) });
    if (reading.kind === 'opens') return t('events.calendar.reading.opens', { day: formatNearDay(reading.day, today) });
    if (reading.kind !== 'daysLeft') return t(`events.calendar.reading.${reading.kind}`);

    return reading.days === 0 ? t('events.calendar.reading.lastDay') : t('events.calendar.reading.daysLeft', { n: reading.days }, reading.days);
}

function overlapTexts(event: UnconfirmedEvent, all: UnconfirmedEvent[]): string[] {
    const { sure, maybe } = overlapsOf(event, all);
    const names = (events: UnconfirmedEvent[]) => events.map((other) => other.name).join(', ');

    return [
        sure.length ? t('events.calendar.overlap', { names: names(sure) }) : null,
        maybe.length ? t('events.calendar.maybeOverlap', { names: names(maybe) }) : null,
    ].filter((text) => text !== null);
}

function confirmedReading(event: UnconfirmedEvent, today: string): string {
    if (event.endDate < today) return capitalize(fromToday(event.endDate, noon(today)));

    return event.startDate <= today ? t('events.list.ongoing') : capitalize(fromToday(event.startDate, noon(today)));
}

const noon = (day: string) => new Date(`${day}T12:00:00Z`);

export function rowOf(event: UnconfirmedEvent, all: UnconfirmedEvent[], period: Period, today: string) {
    const marks = marksOf(event, period);

    return {
        id: event.id,
        name: event.name,
        placeAndDates: [event.location, eventDates(event)].filter(Boolean).join(', '),
        priority: event.priority > 0 ? priorityText(event.priority) : null,
        reading: event.status === 'confirmed' ? confirmedReading(event, today) : readingText(readingOf(event, today), today),
        tone: toneOf(event, today),
        overlaps: overlapTexts(event, all),
        marks,
        texts: textsOf(event, marks, period),
    };
}
