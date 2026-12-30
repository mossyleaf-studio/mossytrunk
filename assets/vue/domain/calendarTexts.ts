const CHAR_DAYS = 4;
const GAP_DAYS = 3;

export type Side = 'right' | 'left' | 'above' | 'below';

export interface Span {
    from: number;
    to: number;
}

export interface TextWanted extends Span {
    text: string;
    sides: Side[];
}

export interface TextPlace {
    side: Side;
    at: number;
    end: boolean;
}

type Candidate = TextPlace & Span;

function candidates(side: Side, mark: Span, width: number, days: number): Candidate[] {
    if (side === 'right') return [{ side, at: mark.to, end: false, from: mark.to + GAP_DAYS, to: mark.to + GAP_DAYS + width }];
    if (side === 'left') return [{ side, at: mark.from, end: true, from: mark.from - GAP_DAYS - width, to: mark.from - GAP_DAYS }];

    return [mark.to - width, mark.from, mark.to + GAP_DAYS, mark.from - GAP_DAYS - width].map((wanted) => {
        const from = Math.max(0, Math.min(wanted, days - width));
        const end = from + width >= days;

        return { side, end, at: end ? days : from, from, to: from + width };
    });
}

const meets = (a: Span, b: Span) => a.from < b.to && b.from < a.to;

export function placeTexts(marks: Span[], wanted: TextWanted[], days: number): TextPlace[] {
    const taken: Record<'middle' | 'above' | 'below', Span[]> = { middle: [...marks], above: [], below: [] };
    const lineOf = (side: Side) => (side === 'above' || side === 'below' ? side : 'middle');

    return wanted.map((text) => {
        const width = text.text.length * CHAR_DAYS + GAP_DAYS;
        const tried = text.sides.flatMap((side) => candidates(side, text, width, days));
        const free = tried.find((place) => place.from >= 0 && place.to <= days && !taken[lineOf(place.side)].some((other) => meets(place, other)));
        const place = free ?? candidates('below', text, width, days)[0] ?? { side: 'below', at: 0, end: false, from: 0, to: width };
        taken[lineOf(place.side)].push(place);

        return { side: place.side, at: place.at, end: place.end };
    });
}
