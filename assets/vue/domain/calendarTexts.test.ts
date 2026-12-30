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

    it('writes a closing day above its edge, ending on it, when the event follows', () => {
        const closing: TextWanted = { text: '20 déc.', from: 200, to: 200, sides: ['right', 'above', 'below'] };

        expect(placeTexts([{ from: 100, to: 200 }, { from: 201, to: 210 }], [closing], 365)[0]).toEqual({ side: 'above', at: 169, end: false });
    });

    it('counts the padding of a text before a mark of the last month', () => {
        const closing: TextWanted = { text: '1 Nov', from: 335, to: 335, sides: ['right', 'above', 'below'] };

        expect(placeTexts([{ from: 200, to: 335 }, { from: 359, to: 365 }], [closing], 365)[0]?.side).toBe('above');
    });

    it('anchors a text of the last days on the right edge', () => {
        expect(placeTexts([{ from: 0, to: 365 }], [wanted(360, 365)], 365)[0]).toEqual({ side: 'above', at: 365, end: true });
    });
});
