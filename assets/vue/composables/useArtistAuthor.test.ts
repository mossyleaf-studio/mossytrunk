import { describe, expect, it, vi } from 'vitest';
import type { Cents } from '../domain/cents.ts';
import type { ArtistAuthorStatus } from '../domain/accounting.ts';

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: vi.fn() }));

const { defaultArtistYear } = await import('./useArtistAuthor.ts');

const years = (...statuses: ArtistAuthorStatus[]) => statuses.map((status, index) => ({ year: 2026 - index, status, income: 0 as Cents, rate: 12.17, contribution: 0 as Cents, declaredIncome: null, declaredAt: null, commissions: [] }));

describe('the artist-author year shown first', () => {
    it('is the oldest year to declare or changed', () => {
        expect(defaultArtistYear(years('current', 'due', 'changed', 'declared'))?.year).toBe(2024);
    });

    it('is the current year when nothing waits', () => {
        expect(defaultArtistYear(years('current', 'declared'))?.year).toBe(2026);
    });
});
