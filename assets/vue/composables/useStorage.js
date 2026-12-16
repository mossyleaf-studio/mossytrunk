export function readStored(kind, key, fallback) {
    try {
        const raw = window[kind].getItem(key);
        return raw === null ? fallback : JSON.parse(raw);
    } catch {
        return fallback;
    }
}

export function writeStored(kind, key, value) {
    try {
        if (value === null) window[kind].removeItem(key);
        else window[kind].setItem(key, JSON.stringify(value));
    } catch {
        return;
    }
}
