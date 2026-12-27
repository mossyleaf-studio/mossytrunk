import { useSession } from './useSession.ts';

type StorageKind = 'localStorage' | 'sessionStorage';

const store = (kind: StorageKind): Storage => (kind === 'sessionStorage' ? sessionStorage : localStorage);

const scoped = (key: string): string => `${useSession()?.workspace ?? ''}:${key}`;

const sameKindAs = <T>(fallback: T) => (value: unknown): value is T => fallback === null || typeof value === typeof fallback;

export function readStored<T>(kind: StorageKind, key: string, fallback: T, accepts: (value: unknown) => value is T = sameKindAs(fallback)): T {
    try {
        const raw = store(kind).getItem(scoped(key));
        const value: unknown = raw === null ? fallback : JSON.parse(raw);
        return accepts(value) ? value : fallback;
    } catch {
        return fallback;
    }
}

export function writeStored(kind: StorageKind, key: string, value: unknown): void {
    try {
        if (value === null) store(kind).removeItem(scoped(key));
        else store(kind).setItem(scoped(key), JSON.stringify(value));
    } catch {
        return;
    }
}
