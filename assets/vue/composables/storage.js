import { useSession } from './useSession.js';

const store = (kind) => (kind === 'sessionStorage' ? sessionStorage : localStorage);

const scoped = (key) => `${useSession()?.workspace ?? ''}:${key}`;

export function readStored(kind, key, fallback) {
    try {
        const raw = store(kind).getItem(scoped(key));
        return raw === null ? fallback : JSON.parse(raw);
    } catch {
        return fallback;
    }
}

export function writeStored(kind, key, value) {
    try {
        if (value === null) store(kind).removeItem(scoped(key));
        else store(kind).setItem(scoped(key), JSON.stringify(value));
    } catch {
        return;
    }
}
