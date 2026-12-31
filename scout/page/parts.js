import { inList, press } from './lib/marks.js';
import { LANGUAGES, languageOf } from './lib/messages.js';
import { choice, copyButton, h, isMail, isWeb, outside, say } from './dom.js';
import { save, saved } from './store.js';

const COUNTRY = new Intl.DisplayNames('en', { type: 'region' });
export const countryName = (code) => COUNTRY.of(code);
export const placeOf = ({ city, country }) => [city, country === 'FR' ? null : countryName(country)].filter(Boolean).join(', ');

export const fact = (label, ...value) => (value.flat().filter(Boolean).length ? [h('dt', {}, label), h('dd', {}, ...value)] : null);

export const reach = (value) => (isWeb(value) ? outside(value) : isMail(value) ? h('a', { href: `mailto:${value}` }, value) : value);

const host = (url) => new URL(url).hostname.replace(/^www\./, '');

function sourceLink(url, index, list) {
    const again = list.slice(0, index).filter((other) => host(other) === host(url)).length;

    return [index ? ', ' : '', isWeb(url) ? outside(url, again ? `page ${again + 1}` : host(url)) : url];
}

export const sources = ({ sources: list, checked }) => [
    [...list].sort((a, b) => host(a).localeCompare(host(b))).map(sourceLink),
    h('small', {}, checked ? `Looked up one by one on ${checked}, in search results.` : 'Taken from search results, not yet looked up one by one.'),
];

const NAMES = { person: 'your name', siret: 'SIRET', insurance: 'insurance', email: 'email', phone: 'phone' };
const drafts = new Map();

export const keptDrafts = () => Object.fromEntries(drafts);
export const restoreDrafts = (kept) => Object.entries(kept ?? {}).forEach(([key, draft]) => drafts.set(key, draft));

export function messagePanel(record, title, write, to) {
    const draft = () => drafts.get(record.id) ?? { language: languageOf(record) };
    const subject = h('input', { id: `subject-${record.id}`, type: 'text', oninput: () => keepDraft() });
    const body = h('textarea', { id: `body-${record.id}`, rows: 14, oninput: () => keepDraft() });
    const missing = h('p', { class: 'missing' });
    const keepDraft = () => drafts.set(record.id, { language: draft().language, subject: subject.value, body: body.value });
    const fill = () => {
        const { language, ...typed } = draft();
        const fresh = write(language);
        subject.value = typed.subject ?? fresh.subject;
        body.value = typed.body ?? fresh.body;
        missing.replaceChildren(...(fresh.missing.length
            ? ['Still to fill in: ', fresh.missing.map((name) => NAMES[name]).join(', '), '. ', h('a', { href: '#figures' }, 'Add them once in Your figures')]
            : []));
        missing.hidden = !fresh.missing.length;
    };
    fill();

    return h('section', { class: 'message' },
        h('h3', {}, title),
        to,
        missing,
        choice(`language-${record.id}`, 'Language', LANGUAGES, draft().language, (language) => {
            drafts.set(record.id, { language });
            fill();
        }),
        h('label', { class: 'field', for: subject.id }, h('span', {}, 'Subject'), subject),
        h('label', { class: 'field', for: body.id }, h('span', {}, 'Message'), body),
        h('div', { class: 'buttons' }, copyButton('Copy the message', () => body.value), copyButton('Copy the subject', () => subject.value)),
        h('p', { class: 'soft' }, 'Nothing is sent from here. Copy it, read it, and send it yourself.'));
}

export function followUp(kind, record, statuses, onchange) {
    const kept = () => saved[kind][record.id] ?? {};
    let waiting;
    const put = (change) => {
        save(kind, record.id, { ...kept(), ...change });
        onchange();
    };
    const note = h('textarea', {
        id: `note-${record.id}`, rows: 3, value: kept().note ?? '',
        oninput: ({ target }) => {
            clearTimeout(waiting);
            waiting = setTimeout(() => put({ note: target.value }), 700);
        },
    });

    return h('section', { class: 'follow' },
        h('h3', {}, 'Where you are'),
        choice(`status-${record.id}`, 'Status', statuses, kept().status ?? 'none', (status) => put({ status })),
        h('label', { class: 'field', for: note.id }, h('span', {}, 'Your note'), note));
}

export function pager(items, row, size, atLeast = 0) {
    const list = h('div', { class: 'rows' });
    const more = h('button', { type: 'button', class: 'pill', onclick: () => show(shown + size) });
    let shown = 0;
    const show = (upTo) => {
        list.append(...items.slice(shown, upTo).map(row));
        shown = Math.min(upTo, items.length);
        more.hidden = shown >= items.length;
        more.textContent = `Show ${Math.min(size, items.length - shown)} more of ${items.length - shown}`;
    };
    show(Math.max(size, atLeast));

    return [list, more];
}

export const lazyRow = (id, open, summary, detail) => {
    const row = h('details', { id, open }, summary);
    const build = () => {
        if (row.open && row.children.length === 1) {
            row.append(detail());
        }
    };
    row.addEventListener('toggle', build);
    build();

    return row;
};

const LISTS = { all: 'All', favorite: 'Favourites', hidden: 'Hidden' };
const markOf = (kind, { id }) => saved[kind][id]?.mark ?? null;
export const listed = (kind, record, list) => inList(markOf(kind, record), list);
export const homeList = (kind, record) => (listed(kind, record, 'all') ? 'all' : 'hidden');

export function listTabs(kind, records, current, onpick) {
    const buttons = Object.keys(LISTS).map((list) => h('button', { type: 'button', class: 'pill', onclick: () => onpick(list) }));
    const repaint = () => Object.entries(LISTS).forEach(([list, name], index) => {
        buttons[index].textContent = list === 'all' ? name : `${name} (${records.filter((record) => listed(kind, record, list)).length})`;
        buttons[index].ariaPressed = String(list === current());
    });
    repaint();

    return { node: h('div', { class: 'tabs', role: 'group', 'aria-label': 'Which list' }, buttons), repaint };
}

export function markable(kind, record, row, belongs, onchange) {
    const mark = (pressed) => () => {
        const now = press(markOf(kind, record), pressed);
        say(now ? `${record.name} is now in ${LISTS[now]}.` : `${record.name} is out of ${LISTS[pressed]}.`);
        save(kind, record.id, { ...saved[kind][record.id], mark: now });
        onchange();
        if (item.hidden) {
            const others = [...item.parentElement.children].filter((other) => other === item || !other.hidden);
            const place = others.indexOf(item);
            (others[place + 1] ?? others[place - 1])?.querySelector('summary, a').focus({ preventScroll: true });
        }
    };
    const star = h('button', { type: 'button', class: 'star', 'aria-label': `Favourite: ${record.name}`, onclick: mark('favorite') });
    const hide = h('button', { type: 'button', onclick: mark('hidden') });
    const item = h('div', { class: 'item' }, row, h('div', { class: 'marks' }, star, hide));
    const repaint = () => {
        const favorite = markOf(kind, record) === 'favorite';
        star.textContent = favorite ? '★' : '☆';
        star.ariaPressed = String(favorite);
        star.title = favorite ? 'Take out of favourites' : 'Add to favourites';
        hide.textContent = markOf(kind, record) === 'hidden' ? 'Show' : 'Hide';
        hide.ariaLabel = `${hide.textContent} ${record.name}`;
        item.hidden = !belongs(record);
    };
    repaint();

    return { item, repaint };
}
