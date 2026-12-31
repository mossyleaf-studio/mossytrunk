import { application } from './lib/messages.js';
import { forecast, phase } from './lib/profit.js';
import { about, choice, count, days, h, money, outside, plural } from './dom.js';
import { countryName, fact, followUp, homeList, lazyRow, listed, listTabs, markable, messagePanel, pager, placeOf, reach, sources } from './parts.js';
import { saved } from './store.js';

const PAGE = 40;
const SOON_DAYS = 30;
const SOON_PAGE = 6;
const DAY_LENGTH = 86400000;
const COUNTDOWN = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
export const EVENT_STATUS = { none: 'Not started', to_apply: 'To apply', applied: 'Applied', accepted: 'Accepted', refused: 'Refused' };
const KINDS = {
    all: 'Every kind', convention: 'Conventions', creators_market: 'Creator markets', illustration_fair: 'Illustration fairs', craft_fair: 'Craft fairs',
    fantasy_fair: 'Fantasy and medieval', christmas_market: 'Christmas markets', other_fair: 'Other fairs',
};
const KIND = {
    convention: 'convention', creators_market: 'creator market', illustration_fair: 'illustration fair', craft_fair: 'craft fair',
    fantasy_fair: 'fantasy or medieval fair', christmas_market: 'Christmas market', other_fair: 'fair',
};
const VISITOR_RULES = 'https://www.gov.uk/guidance/immigration-rules/immigration-rules-appendix-v-visitor';
const SELLING = {
    GB: () => ['A visitor may not sell to the public there: someone on the stand needs the right to work in the United Kingdom. Read ', outside(VISITOR_RULES, 'rule V 4.4'), ' before you apply.'],
    CH: () => ['Declare what you bring to sell at the border. The VAT is paid at customs, on what you sell.'],
};
const HIDDEN_COUNTRIES = ['GB'];
const PHASES = { can: 'You can still apply', open: 'Open now', later: 'Opens later', ask: 'Ask the organiser', closed: 'Closed', mine: 'The ones you follow', any: 'Any state' };
const SORTS = { profit: 'Expected profit', perDay: 'Profit per day', start: 'Date', closes: 'Closing date' };

const EVERY = { search: '', kind: 'all', country: 'all', phase: 'any' };
export const eventFilters = { ...EVERY, phase: 'can', sort: 'profit', list: 'all' };

const byProfit = (a, b) => b.forecast.profit - a.forecast.profit;
const ORDER = {
    profit: byProfit,
    perDay: (a, b) => b.forecast.perDay - a.forecast.perDay,
    start: (a, b) => (nextDate(a) ?? '9').localeCompare(nextDate(b) ?? '9') || byProfit(a, b),
    closes: (a, b) => (a.application_closes ?? '9').localeCompare(b.application_closes ?? '9') || byProfit(a, b),
};
const nextDate = ({ date_status, start }) => (date_status === 'announced' ? start : null);
const statusOf = ({ id }) => saved.events[id]?.status ?? 'none';

function chosen({ search, kind, country, phase: wanted, sort, list }, events) {
    const words = search.toLowerCase().split(/\s+/).filter(Boolean);
    const inPhase = {
        can: (event) => ['open', 'later', 'ask'].includes(event.phase) && event.for_creators !== 'no',
        any: () => true,
        mine: (event) => statusOf(event) !== 'none',
    }[wanted] ?? ((event) => event.phase === wanted);

    return events.filter((event) => listed('events', event, list)
        && inPhase(event)
        && (kind === 'all' || event.kind === kind)
        && (country === 'all' || event.country === country)
        && words.every((word) => event.text.includes(word))).sort(ORDER[sort]);
}

export function rankEvents(events, figures, market, today) {
    return events.filter(({ country }) => !HIDDEN_COUNTRIES.includes(country)).map((event) => ({
        ...event,
        forecast: forecast(event, figures, market),
        phase: phase(event, today),
        text: [event.name, event.city, event.area, countryName(event.country), event.themes.join(' ')].join(' ').toLowerCase(),
    })).filter((event) => event.phase !== 'past');
}

function dateText(event) {
    if (event.date_status === 'announced') {
        return days(event.start, event.end);
    }

    return event.start ? `Next date not announced, last held ${days(event.start, event.end)}` : 'Date not found';
}

function applyText(event) {
    if (event.phase === 'closed') {
        return 'Applications closed';
    }
    if (event.phase === 'open') {
        return event.application_closes ? `Open until ${days(event.application_closes)}` : 'Open now';
    }

    return event.phase === 'later' ? `Opens ${days(event.application_opens)}` : 'Ask the organiser';
}

function guessText({ standPaid, standShare }) {
    if (standPaid !== null) {
        return 'your own expenses there, less the travel';
    }

    return standShare === null ? 'the middle price of the events that publish one' : `${Math.round(standShare * 100)} % of the sales, the share your own stands took at events of this kind`;
}

function standText({ price_status, stand_price, stand_price_text, forecast: { stand, standWorth, manned, ...guess } }) {
    if (price_status === 'free') {
        return 'Free';
    }
    if (stand_price) {
        return [money(stand_price), stand_price_text ? h('small', {}, stand_price_text) : null];
    }

    return ['No published price found', h('small', {}, `Counted at ${about(stand)}: ${guessText(guess)}. Worth taking below ${about(Math.max(0, standWorth))} for ${plural(manned, 'day')}.`)];
}

function travelText({ lat, near, forecast: { travel, km, crossing } }) {
    if (travel === null) {
        return Number.isFinite(lat) ? h('a', { href: '#figures' }, 'Not counted: add your home town') : 'Not counted: its town was not found';
    }
    const way = { train: `train to London${km >= 1 ? `, then ${count(Math.round(km))} km` : ''}`, ferry: `ferry and ${count(Math.round(km))} km` }[crossing] ?? `${count(Math.round(km))} km away`;

    return `− ${about(travel)}, ${way}${near ? '. Rough: its town is not known, only its area' : ''}`;
}

function sums(event) {
    const { sales, been, goods, vat, vatRate, urssaf, stand, standKnown, profit, low, high, perDay, days: length, manned, crowdKnown } = event.forecast;

    return h('section', { class: 'sums' },
        h('h3', {}, 'What it should bring'),
        h('dl', {},
            fact('Sales', about(sales), been && h('small', {}, `What you sold at ${been.name}`)),
            vat > 0 && fact(`VAT in ${countryName(event.country)}`, `− ${about(vat)}, ${Number((vatRate * 100).toFixed(1))} % on the price before tax`),
            fact('Cost of goods', `− ${about(goods)}`),
            fact('URSSAF', `− ${about(urssaf)}`),
            fact(standKnown ? 'Stand' : 'Stand, guessed', `− ${about(stand)}`),
            fact('Travel and nights', travelText(event))),
        h('p', { class: 'total' }, h('b', {}, about(profit)), ` profit, somewhere between ${about(low)} and ${about(high)}`),
        h('p', { class: 'soft' }, `${about(perDay)} a day over ${plural(manned, 'day')}${length > manned ? `, counting only ${manned} of its ${length} days` : ''}. `,
            been ? 'Uses what you sold there last time.' : crowdKnown ? 'Uses the published number of visitors.' : 'The number of visitors is not published, so it is guessed from the kind of event and the size of the town.'));
}

function detail(event, facts, repaint) {
    return h('div', { class: 'detail' },
        h('div', {},
            sums(event),
            h('section', {}, h('h3', {}, 'What is known'),
                h('dl', {},
                    fact('Dates', dateText(event)),
                    fact('Place', [event.venue, placeOf(event)].filter(Boolean).join(', ')),
                    fact('Visitors', event.attendance_text ?? (event.attendance ? count(event.attendance) : 'No published figure found')),
                    fact('Stand', standText(event)),
                    fact('Application', applyText(event)),
                    fact('Selling there', ...(SELLING[event.country]?.() ?? [])),
                    fact('For creators', { yes: 'Yes', no: 'No sign that creators can apply', unknown: 'Not said' }[event.for_creators]),
                    fact('Rules', event.rules),
                    fact('Themes', event.themes.join(', ')),
                    fact('Note', event.note),
                    fact('Found in', sources(event)))),
            followUp('events', event, EVENT_STATUS, repaint)),
        messagePanel(event, 'Your application', (language) => application(event, facts, language),
            h('dl', {},
                fact('Apply at', event.application_url ? reach(event.application_url) : 'No form found: write to the organiser'),
                fact('Contact', reach(event.contact)),
                fact('Website', reach(event.website)))));
}

const soonRow = (event, today) => h('a', { class: 'row', href: `#event-${event.id}` },
    h('b', { class: 'sum' }, COUNTDOWN.format((Date.parse(event.application_closes) - Date.parse(today)) / DAY_LENGTH, 'day'), h('small', {}, days(event.application_closes))),
    h('span', { class: 'name' }, event.name, h('small', {}, placeOf(event))),
    h('span', { class: 'when' }, `${about(event.forecast.profit)} profit`));

const EMPTY = {
    all: 'No event matches. Clear the search or pick another state.',
    favorite: 'No favourite here. Press the star of an event to add it.',
    hidden: 'No hidden event here. Press Hide on an event to move it here.',
};

export function eventsView({ events, facts, today, focus, onstatus }) {
    const aimed = events.find(({ id }) => id === focus);
    if (aimed && !chosen(eventFilters, [aimed]).length) {
        Object.assign(eventFilters, EVERY, { list: homeList('events', aimed) });
    }
    const box = h('div', { class: 'list' });
    const body = h('div', {});
    const heading = h('h2', {});
    const soonBox = h('section', { class: 'soon list' });
    const limit = new Date(Date.parse(today) + SOON_DAYS * DAY_LENGTH).toJSON().slice(0, 10);
    const belongs = (event) => listed('events', event, eventFilters.list);
    const isSoon = (event) => event.application_closes >= today && event.application_closes <= limit && event.for_creators !== 'no'
        && !['applied', 'accepted', 'refused'].includes(statusOf(event)) && belongs(event);
    const said = h('p', { class: 'found', role: 'status' });
    let paint = [];
    let soonPaint = [];
    const repaint = () => {
        [...paint, ...soonPaint].forEach((one) => one());
        const found = chosen(eventFilters, events).length;
        said.textContent = found ? `${plural(found, 'event')}, best first by ${SORTS[eventFilters.sort].toLowerCase()}` : EMPTY[eventFilters.list];
        const soon = eventFilters.list === 'hidden' ? 0 : events.filter(isSoon).length;
        heading.textContent = `${plural(soon, 'application')} closing within ${SOON_DAYS} days`;
        soonBox.hidden = !soon;
        tabs.repaint();
        onstatus();
    };
    const row = (event) => {
        const mine = h('span', { class: 'mine' });
        const marked = markable('events', event, lazyRow(`event-${event.id}`, event.id === focus,
            h('summary', { class: 'row' },
                h('b', { class: 'sum' }, about(event.forecast.profit)),
                h('span', { class: 'name' }, event.name, h('small', {}, `${placeOf(event)} · ${KIND[event.kind]}`)),
                h('span', { class: 'when' }, dateText(event)),
                h('span', { class: `state ${event.phase}` }, applyText(event)),
                mine),
            () => detail(event, facts, repaint)), belongs, repaint);
        const paintStatus = () => {
            const status = statusOf(event);
            mine.textContent = status === 'none' ? '' : EVENT_STATUS[status];
            mine.dataset.status = status;
        };
        paintStatus();
        paint.push(paintStatus, marked.repaint);

        return marked.item;
    };
    const markedSoon = (event) => {
        const marked = markable('events', event, soonRow(event, today), isSoon, repaint);
        soonPaint.push(marked.repaint);

        return marked.item;
    };
    const list = () => {
        const found = chosen(eventFilters, events);
        paint = [];
        box.replaceChildren(said, ...pager(found, row, PAGE, focus ? found.findIndex(({ id }) => id === focus) + 1 : 0));
        repaint();
    };
    const pick = (name) => (value) => {
        eventFilters[name] = value;
        list();
    };
    const countries = Object.fromEntries([['all', 'Every country'], ...[...new Set(events.map(({ country }) => country))].sort().map((code) => [code, countryName(code)])]);
    const draw = () => {
        soonPaint = [];
        soonBox.replaceChildren(heading, ...pager(events.filter(isSoon).sort(ORDER.closes), markedSoon, SOON_PAGE));
        body.replaceChildren(
            soonBox,
            h('form', { class: 'filters', onsubmit: (submit) => submit.preventDefault() },
                h('label', { class: 'field wide', for: 'search-events' }, h('span', {}, 'Search'),
                    h('input', { id: 'search-events', type: 'search', placeholder: 'Name, town, theme', value: eventFilters.search, oninput: ({ target }) => pick('search')(target.value) })),
                choice('filter-phase', 'Application', PHASES, eventFilters.phase, pick('phase')),
                choice('filter-kind', 'Kind', KINDS, eventFilters.kind, pick('kind')),
                choice('filter-country', 'Country', countries, eventFilters.country, pick('country')),
                choice('filter-sort', 'Best first by', SORTS, eventFilters.sort, pick('sort'))),
            box);
        list();
    };
    const tabs = listTabs('events', events, () => eventFilters.list, (picked) => {
        Object.assign(eventFilters, EVERY, { list: picked, phase: picked === 'all' ? 'can' : 'any' });
        draw();
    });
    draw();

    return { node: h('div', {}, tabs.node, body), repaint };
}
