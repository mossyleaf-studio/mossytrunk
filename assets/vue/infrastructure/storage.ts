import { useSession } from './useSession.ts';

type StorageKind = 'localStorage' | 'sessionStorage';

const store = (kind: StorageKind): Storage => (kind === 'sessionStorage' ? sessionStorage : localStorage);

const scoped = (key: string): string => `${useSession()?.workspace ?? ''}:${key}`;

export function readStored<T>(kind: StorageKind, key: string, fallback: T): T {
    try {
        const raw = store(kind).getItem(scoped(key));
        return raw === null ? fallback : JSON.parse(raw);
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
