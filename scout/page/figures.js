import { townName } from './lib/records.js';
import { BRIEF, resultOf } from './lib/profit.js';
import { about, choice, h, money, plural } from './dom.js';
import { drop, save, saved } from './store.js';

const KINDS = {
    convention: 'Convention', creators_market: 'Creator market', illustration_fair: 'Illustration fair', craft_fair: 'Craft fair',
    fantasy_fair: 'Fantasy or medieval fair', christmas_market: 'Christmas market', other_fair: 'Other fair',
};

const number = (text) => {
    const value = Number(text.replace(/[\s€]/g, '').replace(',', '.'));

    return text.trim() && Number.isFinite(value) && value >= 0 ? value : null;
};

function entry(id, label, value, onsave, { hint, type = 'text', mode, complete = 'off' } = {}) {
    const note = `${id}-hint`;

    return h('label', { class: 'field', for: id }, h('span', {}, label),
        h('input', { id, type, inputmode: mode, autocomplete: complete, value: value ?? '', 'aria-describedby': hint ? note : null, onchange: ({ target }) => onsave(target.value.trim()) }),
        hint ? h('small', { id: note }, hint) : null);
}

export const mine = () => saved.figures.main ?? {};
export const pastEvents = () => Object.values(saved.past);

export const findTown = (towns, name) => towns.find((town) => townName(town.name) === townName(name)) ?? null;

export function needs() {
    const { person, siret, insurance, email, phone, home, wholesale, minimum } = mine();
    const past = pastEvents().filter(({ sales, days }) => sales > 0 && days > 0);

    return [
        past.length < 2 && ['past', 'What your past events sold and cost', `Two events at least. Without them every amount rests on the ${money(BRIEF.sales)} per event of the brief.`],
        !home && ['home', 'The town you leave from', 'Without it, travel and nights away are not taken off the profit.'],
        !(person && siret && insurance && email && phone) && ['contact', 'Your name, SIRET, insurance, email and phone', 'They fill the gaps in every application and message.'],
        !(wholesale && minimum) && ['trade', 'Your trade price and minimum order', 'The order page shows draft prices at half the shop price.'],
    ].filter(Boolean);
}

function pastEvent(id, onchange) {
    const event = () => saved.past[id] ?? {};
    const put = (name, read = (text) => text || null) => (text) => {
        save('past', id, { ...event(), [name]: read(text) });
        paint();
        onchange();
    };
    const result = h('p', { class: 'total' });
    const paint = () => {
        const { sales, days } = event();
        result.textContent = sales > 0 && days > 0
            ? `${about(resultOf(event(), mine().urssaf ?? BRIEF.urssaf))} left after URSSAF, goods and expenses, ${about(resultOf(event(), mine().urssaf ?? BRIEF.urssaf) / days)} a day`
            : 'Fill in at least the sales and the number of days.';
    };
    const box = h('fieldset', { class: 'past' },
        h('legend', {}, event().name || 'Past event'),
        entry(`name-${id}`, 'Event', event().name, put('name')),
        choice(`kind-${id}`, 'Kind', KINDS, event().kind ?? 'convention', put('kind')),
        entry(`date-${id}`, 'First day', event().date, put('date'), { type: 'date' }),
        entry(`days-${id}`, 'Days', event().days, put('days', number), { mode: 'numeric' }),
        entry(`visitors-${id}`, 'Visitors in all, if known', event().attendance, put('attendance', number), { mode: 'numeric' }),
        entry(`sales-${id}`, 'Sales, €', event().sales, put('sales', number), { mode: 'decimal' }),
        entry(`costs-${id}`, 'Cost of the goods sold, €', event().costs, put('costs', number), { mode: 'decimal' }),
        entry(`expenses-${id}`, 'Stand, travel and nights, €', event().expenses, put('expenses', number), { mode: 'decimal', hint: 'Add the VAT you paid abroad, if any' }),
        result,
        h('button', {
            type: 'button', class: 'pill quiet', onclick: () => {
                drop('past', id);
                box.remove();
                onchange();
                document.getElementById('add-past').focus();
            },
        }, 'Remove this event'));
    paint();

    return box;
}

export function figuresView({ towns, onchange }) {
    const list = h('ul', { class: 'needs' });
    const paintNeeds = () => list.replaceChildren(...(needs().length
        ? needs().map(([anchor, title, why]) => h('li', {}, h('a', { href: `#figures-${anchor}` }, title), h('p', {}, why)))
        : [h('li', {}, 'Nothing is missing for now.')]));
    const changed = () => {
        paintNeeds();
        onchange();
    };
    const put = (name, read = (text) => text || null) => (text) => {
        save('figures', 'main', { ...mine(), [name]: read(text) });
        changed();
    };
    const found = h('p', { class: 'soft', role: 'status' });
    const paintHome = () => {
        const { home } = mine();
        found.textContent = home ? `Distances are counted from ${home.name}.` : 'No town yet.';
    };
    const events = h('div', {}, Object.keys(saved.past).sort((a, b) => (saved.past[a].date ?? '').localeCompare(saved.past[b].date ?? '')).map((id) => pastEvent(id, changed)));
    paintNeeds();
    paintHome();

    return {
        node: h('div', { class: 'figures' },
            h('section', {}, h('h2', {}, 'What I need from you'), list,
                h('p', { class: 'soft' }, saved.state === 'on' ? 'What you type here is saved as you go. Only you can read it, even if you share this page.' : 'Saving is not available here right now: what you type stays only until you close the page.')),
            h('section', { id: 'figures-past' }, h('h2', {}, 'Past events'),
                h('p', {}, `The ranking learns from them: ${plural(pastEvents().filter(({ sales }) => sales > 0).length, 'event')} counted so far.`),
                events,
                h('button', {
                    id: 'add-past', type: 'button', class: 'pill go', onclick: () => {
                        const id = `e${Date.now().toString(36)}`;
                        events.append(pastEvent(id, changed));
                        document.getElementById(`name-${id}`).focus();
                    },
                }, 'Add a past event')),
            h('section', { id: 'figures-home' }, h('h2', {}, 'Travel and charges'),
                h('div', { class: 'grid' },
                    entry('home', 'Town you leave from', mine().home?.name, (text) => {
                        const town = text ? findTown(towns, text) : null;
                        if (text && !town) {
                            found.textContent = `“${text}” is not in the list of towns. Try the nearest bigger town.`;

                            return;
                        }
                        put('home', () => town)(text);
                        paintHome();
                    }),
                    entry('km', 'Cost per kilometre, €', mine().km ?? BRIEF.km, put('km', number), { mode: 'decimal', hint: 'Fuel, tolls and wear' }),
                    entry('night', 'One night away, €', mine().night ?? BRIEF.night, put('night', number), { mode: 'decimal' }),
                    entry('train', 'Train to London and back, €', mine().train ?? BRIEF.train, put('train', number), { mode: 'decimal', hint: 'One person. My guess: fares move a lot, so put what you really pay' }),
                    entry('ferry', 'Ferry to Corsica and back, €', mine().ferry ?? BRIEF.ferry, put('ferry', number), { mode: 'decimal', hint: 'With the car. My guess' }),
                    entry('urssaf', 'URSSAF, %', Math.round((mine().urssaf ?? BRIEF.urssaf) * 1000) / 10, put('urssaf', (text) => (number(text) === null ? null : number(text) / 100)), { mode: 'decimal', hint: '12.8 % in MossyTrunk’s rules' })),
                found),
            h('section', { id: 'figures-contact' }, h('h2', {}, 'For your applications'),
                h('div', { class: 'grid' },
                    entry('person', 'Your name', mine().person, put('person'), { complete: 'name' }),
                    entry('siret', 'SIRET', mine().siret, put('siret'), { mode: 'numeric' }),
                    entry('insurance', 'Insurer and policy number', mine().insurance, put('insurance'), { hint: 'Public liability, which most organisers ask for' }),
                    entry('email', 'Email', mine().email, put('email'), { type: 'email', complete: 'email' }),
                    entry('phone', 'Phone', mine().phone, put('phone'), { type: 'tel', complete: 'tel' }),
                    entry('stand', 'Stand you need', mine().stand, put('stand'), { hint: 'Left empty, the messages ask for about 2 m and one table' }))),
            h('section', { id: 'figures-trade' }, h('h2', {}, 'For the shops'),
                h('div', { class: 'grid' },
                    entry('wholesale', 'Trade price, % of the shop price', mine().wholesale, put('wholesale', number), { mode: 'decimal', hint: 'Shops usually pay about half' }),
                    entry('minimum', 'Minimum order, €', mine().minimum, put('minimum', number), { mode: 'decimal' })),
                h('p', { class: 'soft' }, 'Tell me once these two are set: I then put them on the order page and remove its “draft prices” line. Tell me too which other designs to add. It shows the original designs of your website, and none based on licensed characters.'))),
    };
}

