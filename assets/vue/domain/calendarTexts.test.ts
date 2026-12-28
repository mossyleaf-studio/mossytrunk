import { describe, expect, it } from 'vitest';
import { placeTexts, type TextWanted } from './calendarTexts.ts';

const wanted = (from: number, to: number): TextWanted => ({ text: '20 déc.', from, to, sides: ['right', 'left', 'above', 'below'] });
const sides = (marks: [number, number][], texts: [number, number][]) => placeTexts(marks.map(([from, to]) => ({ from, to })), texts.map(([from, to]) => wanted(from, to)), 365).map((place) => place.side);

describe('calendar texts', () => {
    it('tries right, left, above then below, inside the period', () => {
        expect(sides([[100, 120]], [[100, 120]])).toEqual(['right']);
        expect(sides([[340, 365]], [[340, 365]])).toEqual(['left']);
        expect(sides([[0, 365]], [[100, 120], [100, 120]])).toEqual(['above', 'above']);
    });

    it('keeps two texts of close dates apart', () => {
        expect(sides([[100, 120], [122, 130]], [[100, 120], [122, 130]])).toEqual(['left', 'right']);
    });

    it('anchors a text of the last days on the right edge', () => {
        expect(placeTexts([{ from: 0, to: 365 }], [wanted(360, 365)], 365)[0]).toEqual({ side: 'above', at: 365, end: true });
    });
});
