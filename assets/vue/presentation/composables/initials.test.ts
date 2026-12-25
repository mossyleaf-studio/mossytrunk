import { describe, expect, it } from 'vitest';
import { initials } from './initials.ts';

describe('initials', () => {
    it('takes the first letter of the first two words', () => {
        expect(initials('Atelier Mousse')).toBe('AM');
        expect(initials('Atelier de la Mousse')).toBe('AD');
    });

    it('takes the first two characters of a single word', () => {
        expect(initials('mossyleaf')).toBe('MO');
        expect(initials('x')).toBe('X');
    });

    it('cuts on graphemes, never inside a surrogate pair', () => {
        expect(initials('🌿🍂 Atelier')).toBe('🌿A');
        expect(initials('🌿🍂')).toBe('🌿🍂');
    });

    it('is empty for an empty name', () => {
        expect(initials('   ')).toBe('');
    });
});
