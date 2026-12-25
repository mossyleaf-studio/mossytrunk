import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, reactive } from 'vue';

type Counts = Record<string, number | null>;

let workspace: string | undefined;
vi.mock('../infrastructure/useSession.ts', () => ({ useSession: () => ({ workspace }) }));

const { useStockCountDraft } = await import('./useStockCountDraft.ts');

const entries = new Map<string, string>();
vi.stubGlobal('localStorage', { getItem: (key: string) => entries.get(key) ?? null, setItem: (key: string, value: string) => entries.set(key, value), removeItem: (key: string) => entries.delete(key) });

beforeEach(() => {
    entries.clear();
    workspace = 'Atelier Mousse';
    vi.useFakeTimers();
});

afterEach(() => vi.useRealTimers());

function draftOf(eventId: string, counts: Counts) {
    let draft!: ReturnType<typeof useStockCountDraft>;
    createApp({
        setup() {
            draft = useStockCountDraft(eventId, counts);
            return () => null;
        },
    }).mount(document.createElement('div'));
    return draft;
}

async function typed(counts: Counts, key: string, value: number) {
    counts[key] = value;
    await nextTick();
    vi.advanceTimersByTime(400);
}

describe('useStockCountDraft', () => {
    it('keeps the counts typed so far and restores them for the same event', async () => {
        const counts = reactive<Counts>({});
        draftOf('e1', counts);
        await typed(counts, 'p1|', 7);

        const reopened = reactive<Counts>({});
        draftOf('e1', reopened).restore();
        expect(reopened).toEqual({ 'p1|': 7 });
    });

    it('keeps a draft per event and per workspace', async () => {
        const counts = reactive<Counts>({});
        draftOf('e1', counts);
        await typed(counts, 'p1|', 7);

        const other = reactive<Counts>({});
        draftOf('e2', other).restore();
        workspace = 'Autre atelier';
        draftOf('e1', other).restore();
        expect(other).toEqual({});
    });

    it('forgets the draft once the count is saved', async () => {
        const counts = reactive<Counts>({});
        const draft = draftOf('e1', counts);
        await typed(counts, 'p1|', 7);
        draft.forget();

        const reopened = reactive<Counts>({});
        draftOf('e1', reopened).restore();
        expect(reopened).toEqual({});
    });

    it('restores a draft saved a day ago', async () => {
        const counts = reactive<Counts>({});
        draftOf('e1', counts);
        await typed(counts, 'p1|', 7);
        vi.setSystemTime(Date.now() + 24 * 3600 * 1000);

        const reopened = reactive<Counts>({});
        draftOf('e1', reopened).restore();
        expect(reopened).toEqual({ 'p1|': 7 });
    });

    it('ignores and forgets a draft older than a week', async () => {
        const counts = reactive<Counts>({});
        draftOf('e1', counts);
        await typed(counts, 'p1|', 7);
        vi.setSystemTime(Date.now() + 8 * 24 * 3600 * 1000);

        const reopened = reactive<Counts>({});
        draftOf('e1', reopened).restore();
        expect(reopened).toEqual({});
        expect(entries.size).toBe(0);
    });

    it('ignores and forgets a draft saved before drafts were versioned', () => {
        entries.set('Atelier Mousse:mossytrunk.stock-count-draft.e1', JSON.stringify({ 'p1|': 7 }));

        const reopened = reactive<Counts>({});
        draftOf('e1', reopened).restore();
        expect(reopened).toEqual({});
        expect(entries.size).toBe(0);
    });

    it('forgets a draft saved before the last stock check of the event', async () => {
        const counts = reactive<Counts>({});
        draftOf('e1', counts);
        await typed(counts, 'p1|', 7);

        const reopened = reactive<Counts>({});
        draftOf('e1', reopened).restore(new Date(Date.now() + 1000).toISOString());
        expect(reopened).toEqual({});
        expect(entries.size).toBe(0);
    });

    it('keeps a count typed before an out of date draft is judged', async () => {
        const counts = reactive<Counts>({});
        draftOf('e1', counts);
        await typed(counts, 'p1|', 7);
        const lastCheck = new Date(Date.now() + 1).toISOString();
        vi.advanceTimersByTime(10);

        const reopened = reactive<Counts>({});
        const draft = draftOf('e1', reopened);
        await typed(reopened, 'p2|', 5);
        draft.restore(lastCheck);

        const again = reactive<Counts>({});
        draftOf('e1', again).restore(lastCheck);
        expect(again).toEqual({ 'p2|': 5 });
    });

    it('restores a draft saved after the last stock check of the event', async () => {
        const counts = reactive<Counts>({});
        draftOf('e1', counts);
        await typed(counts, 'p1|', 7);

        const reopened = reactive<Counts>({});
        draftOf('e1', reopened).restore(new Date(Date.now() - 1000).toISOString());
        expect(reopened).toEqual({ 'p1|': 7 });
    });
});
