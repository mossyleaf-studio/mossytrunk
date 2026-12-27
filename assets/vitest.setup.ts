import { format } from 'node:util';
import { afterEach, beforeAll, beforeEach, vi } from 'vitest';

declare global {
    var __mountedApps: Set<() => void> | undefined;
    var Turbo: { session: { stop(): void; drive: boolean } } | undefined;
    var __VUE_DEVTOOLS_GLOBAL_HOOK__: { emit: (event: string, app: { unmount: () => void }) => void } | undefined;
}

vi.unstubAllGlobals();
vi.restoreAllMocks();
vi.useRealTimers();
vi.resetModules();
const turbo = globalThis.Turbo?.session;
if (turbo) {
    turbo.stop();
    turbo.drive = false;
}

const mountedApps = (globalThis.__mountedApps ??= new Set<() => void>());

globalThis.__VUE_DEVTOOLS_GLOBAL_HOOK__ ??= {
    emit(event, app) {
        if (event !== 'app:init') return;
        const unmount = app.unmount.bind(app);
        const unmountOnce = () => {
            if (mountedApps.delete(unmountOnce)) unmount();
        };
        mountedApps.add(unmountOnce);
        app.unmount = unmountOnce;
    },
};

const isDom = 'happyDOM' in globalThis;

function unmountApps() {
    const apps = [...mountedApps];
    try {
        for (const unmount of apps) unmount();
    } finally {
        mountedApps.clear();
        document.body.replaceChildren();
    }
}

if (isDom) {
    localStorage.clear();
    sessionStorage.clear();
    history.replaceState(null, '', '/');
    for (const element of [document.documentElement, document.body]) {
        for (const name of element.getAttributeNames()) element.removeAttribute(name);
    }
    document.body.replaceChildren();
    afterEach(unmountApps);
}

const printed: string[] = [];
const levels: ('warn' | 'error')[] = ['warn', 'error'];

for (const level of levels) {
    console[level] = (...args: unknown[]) => printed.push(`console.${level}: ${format(...args)}`);
}

function failOnPrinted() {
    const messages = printed.splice(0);
    if (messages.length > 0) throw new Error(messages.join('\n'));
}

beforeEach(() => failOnPrinted);
beforeAll(() => failOnPrinted);
