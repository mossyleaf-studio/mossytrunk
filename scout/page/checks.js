import { BRIEF, perDayIn } from './lib/profit.js';
import { about, h, outside, plural } from './dom.js';
import { mine, pastEvents } from './figures.js';
import { saved } from './store.js';

const share = (part, whole) => (whole ? `${Math.round((part / whole) * 100)} %` : null);
const count = (kind, statuses) => Object.values(saved[kind]).filter(({ status }) => statuses.includes(status)).length;
const ANKORSTORE = 'https://support.ankorstore.com/fr/articles/6190500476-ankorstore-pricing-model-update-january-5-2027';
const line = (label, value, note) => h('div', { class: 'measure' }, h('dt', {}, label), h('dd', {}, h('b', {}, value), note ? h('small', {}, note) : null));

function hidden(checks) {
    if (!checks) {
        return h('p', {}, 'Not scored yet.');
    }

    return [
        h('dl', { class: 'measures' }, checks.lines.map(({ label, right, of, note }) => line(label, `${right} of ${of}`, [share(right, of), note].filter(Boolean).join(', ')))),
        h('p', { class: 'soft' }, checks.note),
    ];
}

export function checksView({ events, shops, checks, built }) {
    const urssaf = mine().urssaf ?? BRIEF.urssaf;
    const before = perDayIn(pastEvents(), '2026', urssaf);
    const later = pastEvents().map(({ date }) => date?.slice(0, 4)).filter((year) => year > '2026').sort().at(-1);
    const since = later ? perDayIn(pastEvents(), later, urssaf) : null;
    const contacted = count('shops', ['contacted', 'first_order', 'reordered', 'refused']);
    const ordered = count('shops', ['first_order', 'reordered']);
    const reordered = count('shops', ['reordered']);
    const looked = (list) => list.filter(({ checked }) => checked).length;

    return {
        node: h('div', { class: 'checks' },
            h('section', {}, h('h2', {}, 'In real use'),
                h('dl', { class: 'measures' },
                    line('Profit per day of event, 2026', before === null ? 'No figures yet' : about(before), before === null ? 'Add your 2026 events in Your figures.' : null),
                    line('Profit per day of event, since', since === null ? 'No figures yet' : about(since), since !== null && before ? `${since >= before ? '+' : '−'}${Math.abs(Math.round((since / before - 1) * 100))} % against 2026` : null),
                    line('First orders per 100 shops contacted', contacted ? String(Math.round((ordered / contacted) * 100)) : 'None contacted yet', contacted ? `${plural(ordered, 'order')} from ${plural(contacted, 'shop')}` : null),
                    line('Reorders per 100 shops contacted', contacted ? String(Math.round((reordered / contacted) * 100)) : 'None contacted yet', contacted ? `${plural(reordered, 'shop')} of ${contacted}` : null)),
                h('p', { class: 'soft' }, 'These follow the statuses you set on events and shops, and the past events you add.')),
            h('section', {}, h('h2', {}, 'Against the hidden check'), hidden(checks)),
            h('section', {}, h('h2', {}, 'Beside what exists'),
                h('dl', { class: 'measures' },
                    line('Shops you write to yourself', 'No commission', 'Also on Ankorstore, when the shop signs up with your own link'),
                    line('Shops that Ankorstore brings', '25 %, then 15 %', 'First order, then reorders. For 30 shops ordering €150 three times a year: about €2,475 the first year'),
                    line('evous.fr event calendar', 'Not compared', 'The site refuses automatic reading, so nothing here comes from it')),
                h('p', { class: 'soft' }, outside(ANKORSTORE, 'Ankorstore’s prices for brands from 5 January 2027'))),
            h('section', {}, h('h2', {}, 'How far the lists go'),
                h('dl', { class: 'measures' },
                    line('Events', plural(events.length, 'event'), `${looked(events)} looked up one by one`),
                    line('Next dates announced', share(events.filter(({ date_status }) => date_status === 'announced').length, events.length), 'The others show their last edition'),
                    line('Stand price published', share(events.filter(({ price_status }) => price_status !== 'not_published').length, events.length), 'The others say “not published”'),
                    line('Shops', plural(shops.length, 'shop'), `${shops.filter(({ fit }) => fit >= 60).length} a good fit, ${looked(shops)} looked up one by one`)),
                h('p', { class: 'soft' }, `Lists built on ${built}.`))),
    };
}
