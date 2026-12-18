import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, reactive } from 'vue';

let workspace;
vi.mock('./useSession.js', () => ({ useSession: () => ({ workspace }) }));

const { useStockCountDraft } = await import('./useStockCountDraft.js');

const entries = new Map();
vi.stubGlobal('localStorage', { getItem: (key) => entries.get(key) ?? null, setItem: (key, value) => entries.set(key, value), removeItem: (key) => entries.delete(key) });

beforeEach(() => {
    entries.clear();
    workspace = 'Atelier Mousse';
    vi.useFakeTimers();
});

afterEach(() => vi.useRealTimers());

async function typed(counts, key, value) {
    counts[key] = value;
    await nextTick();
    vi.advanceTimersByTime(400);
}

describe('useStockCountDraft', () => {
    it('keeps the counts typed so far and restores them for the same event', async () => {
        const counts = reactive({});
        useStockCountDraft('e1', counts);
        await typed(counts, 'p1|', 7);

        const reopened = reactive({});
        useStockCountDraft('e1', reopened).restore();
        expect(reopened).toEqual({ 'p1|': 7 });
    });

    it('keeps a draft per event and per workspace', async () => {
        const counts = reactive({});
        useStockCountDraft('e1', counts);
        await typed(counts, 'p1|', 7);

        const other = reactive({});
        useStockCountDraft('e2', other).restore();
        workspace = 'Autre atelier';
        useStockCountDraft('e1', other).restore();
        expect(other).toEqual({});
    });

    it('forgets the draft once the count is saved', async () => {
        const counts = reactive({});
        const draft = useStockCountDraft('e1', counts);
        await typed(counts, 'p1|', 7);
        draft.forget();

        const reopened = reactive({});
        useStockCountDraft('e1', reopened).restore();
        expect(reopened).toEqual({});
    });

    it('restores a draft saved a day ago', async () => {
        const counts = reactive({});
        useStockCountDraft('e1', counts);
        await typed(counts, 'p1|', 7);
        vi.setSystemTime(Date.now() + 24 * 3600 * 1000);

        const reopened = reactive({});
        useStockCountDraft('e1', reopened).restore();
        expect(reopened).toEqual({ 'p1|': 7 });
    });

    it('ignores and forgets a draft older than a week', async () => {
        const counts = reactive({});
        useStockCountDraft('e1', counts);
        await typed(counts, 'p1|', 7);
        vi.setSystemTime(Date.now() + 8 * 24 * 3600 * 1000);

        const reopened = reactive({});
        useStockCountDraft('e1', reopened).restore();
        expect(reopened).toEqual({});
        expect(entries.size).toBe(0);
    });

    it('ignores and forgets a draft saved before drafts were versioned', () => {
        entries.set('Atelier Mousse:mossytrunk.stock-count-draft.e1', JSON.stringify({ 'p1|': 7 }));

        const reopened = reactive({});
        useStockCountDraft('e1', reopened).restore();
        expect(reopened).toEqual({});
        expect(entries.size).toBe(0);
    });

    it('forgets a draft saved before the last stock check of the event', async () => {
        const counts = reactive({});
        useStockCountDraft('e1', counts);
        await typed(counts, 'p1|', 7);

        const reopened = reactive({});
        useStockCountDraft('e1', reopened).restore(new Date(Date.now() + 1000).toISOString());
        expect(reopened).toEqual({});
        expect(entries.size).toBe(0);
    });

    it('restores a draft saved after the last stock check of the event', async () => {
        const counts = reactive({});
        useStockCountDraft('e1', counts);
        await typed(counts, 'p1|', 7);

        const reopened = reactive({});
        useStockCountDraft('e1', reopened).restore(new Date(Date.now() - 1000).toISOString());
        expect(reopened).toEqual({ 'p1|': 7 });
    });
});
