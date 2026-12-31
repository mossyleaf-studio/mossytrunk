import { say } from './dom.js';

const WAIT_MS = 10000;

const KINDS = ['figures', 'past', 'events', 'shops'];

export const saved = { figures: {}, past: {}, events: {}, shops: {}, state: 'opening' };

let db = null;
let answered = false;
const writing = new Map();

function keep(kind, snap) {
    const heard = Object.fromEntries(snap.docs.map((doc) => [doc.id, doc.data()]));
    const waiting = Object.entries(saved[kind]).filter(([id]) => writing.has(`${kind}/${id}`));
    saved[kind] = { ...heard, ...Object.fromEntries(waiting) };
}

export async function open(onchange) {
    const late = setTimeout(() => {
        saved.state = 'off';
        onchange('state');
    }, WAIT_MS);
    db = (await window.claude?.use?.('db')) ?? null;
    if (!db) {
        clearTimeout(late);
        saved.state = 'off';
        onchange('state');

        return;
    }
    const heard = new Set();
    const fail = () => {
        clearTimeout(late);
        saved.state = 'off';
        onchange('state');
    };
    for (const kind of KINDS) {
        db.collection(kind).onSnapshot((snap) => {
            if (snap.metadata?.fromCache) {
                return;
            }
            keep(kind, snap);
            heard.add(kind);
            if (heard.size === KINDS.length && !answered) {
                answered = true;
                clearTimeout(late);
                saved.state = 'on';
                onchange('state');
            }
            onchange(kind);
        }, fail);
    }
}

async function flush(path) {
    const job = writing.get(path);
    while (job.next) {
        const { data } = job.next;
        job.next = null;
        try {
            await (data ? db.doc(path).set(data) : db.doc(path).delete());
        } catch {
            say('Not saved: try again in a moment.');
        }
    }
    writing.delete(path);
}

function send(path, data) {
    if (!answered) {
        say('Kept on this page only: the storage has not answered yet.');
    } else if (writing.has(path)) {
        writing.get(path).next = { data };
    } else {
        writing.set(path, { next: { data } });
        flush(path);
    }
}

export function save(kind, id, data) {
    saved[kind] = { ...saved[kind], [id]: data };
    send(`${kind}/${id}`, data);
}

export function drop(kind, id) {
    saved[kind] = Object.fromEntries(Object.entries(saved[kind]).filter(([key]) => key !== id));
    send(`${kind}/${id}`, null);
}
