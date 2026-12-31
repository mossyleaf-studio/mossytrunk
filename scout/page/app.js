import { learn, market, shopProfit } from './lib/profit.js';
import { about, h, plural, today } from './dom.js';
import { checksView } from './checks.js';
import { eventFilters, eventsView, rankEvents } from './events.js';
import { figuresView, mine, needs, pastEvents } from './figures.js';
import { keptDrafts, restoreDrafts } from './parts.js';
import { shopFilters, shopsView } from './shops.js';
import { open, saved } from './store.js';

const GOAL = 13000;
const SHOP_YEAR = 450;
const VIEWS = ['events', 'shops', 'figures', 'checks'];
const main = document.getElementById('main');

let lists;
let figures;
let ranked;
let view = null;
let shownAt = null;

const load = async (name) => {
    const answer = await fetch(name);
    if (!answer.ok) {
        throw new Error(`${name}: ${answer.status}`);
    }

    return answer.json();
};

function count() {
    const { person, siret, insurance, email, phone, stand, home, urssaf, km, night, train, ferry } = mine();
    figures = { ...learn({ past: pastEvents(), events: lists.events, home: home ?? null, urssaf: urssaf ?? undefined, km: km ?? undefined, night: night ?? undefined, train: train ?? undefined, ferry: ferry ?? undefined }), facts: { person, siret, insurance, email, phone, stand } };
    ranked = rankEvents(lists.events, figures, lists.market, today());
}

function paintGoal() {
    const accepted = ranked.filter(({ id }) => saved.events[id]?.status === 'accepted');
    const reordering = Object.values(saved.shops).filter(({ status }) => status === 'reordered').length;
    const expected = accepted.reduce((sum, event) => sum + event.forecast.profit, 0) + reordering * shopProfit(SHOP_YEAR, figures);
    const missing = needs().length;
    document.getElementById('goal').replaceChildren(
        h('b', {}, `${about(expected)} of ${about(GOAL)}`), ' expected this year, from ',
        `${plural(accepted.length, 'accepted event')} and ${plural(reordering, 'shop that reorders', 'shops that reorder')}. `,
        ...(missing ? [h('a', { href: '#figures' }, `${plural(missing, 'thing')} needed from you`)] : []));
}

const parts = () => {
    const [, name, id] = /^#(event|shop|figures|events|shops|checks)(?:-(.+))?$/.exec(location.hash) ?? [];

    return { name: { event: 'events', shop: 'shops' }[name] ?? name ?? VIEWS[0], id };
};

function show() {
    const { name, id } = parts();
    if (name === 'figures' && shownAt === 'figures' && id) {
        document.getElementById(`figures-${id}`)?.scrollIntoView();

        return;
    }
    count();
    if (id && name === 'events' && !ranked.some((event) => event.id === id && ['open', 'later', 'ask'].includes(event.phase))) {
        eventFilters.phase = 'closed';
    }
    const onstatus = paintGoal;
    view = {
        events: () => eventsView({ events: ranked, facts: figures.facts, today: today(), focus: id, onstatus }),
        shops: () => shopsView({ shops: lists.shops, facts: figures.facts, trade: lists.about.trade, focus: id, onstatus }),
        figures: () => figuresView({ towns: lists.towns, onchange: () => { count(); paintGoal(); } }),
        checks: () => checksView({ events: ranked, shops: lists.shops, checks: lists.about.checks, built: lists.about.built }),
    }[name]();
    main.replaceChildren(view.node);
    for (const link of document.querySelectorAll('#nav a')) {
        link.ariaCurrent = link.hash === `#${name}` ? 'page' : null;
    }
    if (shownAt && shownAt !== name) {
        scrollTo(0, 0);
    }
    shownAt = name;
    if (id) {
        document.getElementById(name === 'figures' ? `figures-${id}` : `${name.slice(0, -1)}-${id}`)?.scrollIntoView();
    }
    paintGoal();
}

const busy = () => main.contains(document.activeElement) && document.activeElement.matches('input, textarea, select');

function heard(kind) {
    if ((kind === 'events' || kind === 'shops') && view?.repaint) {
        view.repaint();
        paintGoal();
    } else if (!busy() && !main.querySelector('details[open]')) {
        show();
    } else {
        count();
        paintGoal();
    }
}

async function start(kept) {
    Object.assign(eventFilters, kept?.eventFilters);
    Object.assign(shopFilters, kept?.shopFilters);
    restoreDrafts(kept?.drafts);
    try {
        const [events, shops, towns, about] = await Promise.all(['events.json', 'shops.json', 'towns.json', 'about.json'].map(load));
        lists = { events, shops, towns, about, market: market(events) };
    } catch {
        main.replaceChildren(h('p', { class: 'notice' }, 'The lists did not load. Reload the page to try again.'));

        return;
    }
    addEventListener('hashchange', show);
    show();
    await open(heard);
}

window.claude?.hot?.snapshot?.(() => ({ eventFilters: { ...eventFilters }, shopFilters: { ...shopFilters }, drafts: keptDrafts() }));
if (window.claude?.hot?.ready) {
    window.claude.hot.ready(start);
} else {
    start(window.claude?.hot?.data);
}
