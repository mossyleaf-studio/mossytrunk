import { PRODUCTS, TERMS } from './catalogue.js';
import { choice, h, say } from './dom.js';
import { readOrderLink } from './lib/link.js';
import { orderText, shown, starter, tally, tradePrice } from './order.js';
import { moneyIn, PAGE_LANGUAGES, TEXTS } from './texts.js';

const MOST = 999;
const page = document.getElementById('page');
const linked = readOrderLink(location.hash) ?? { shop: '', pick: [], language: 'fr' };
const state = { language: TEXTS[linked.language] ? linked.language : 'en', quantities: {}, buyer: { shop: linked.shop, person: '', address: '', note: '' } };
let photos = {};
let refresh = () => {};

const set = (id, count) => {
    state.quantities[id] = Math.min(MOST, Math.max(0, Math.trunc(Number(count)) || 0));
    refresh();
};

function card(product, text, money, inputs) {
    const { id, kind, retail, soldOut } = product;
    const name = `${product.name[state.language]}, ${text.kinds[kind].toLowerCase()}`;
    const step = (by, label, sign) => h('button', { type: 'button', class: 'step', 'aria-label': `${label}: ${name}`, onclick: () => set(id, (state.quantities[id] ?? 0) + by) }, sign);
    const input = h('input', { type: 'number', inputmode: 'numeric', min: 0, max: MOST, 'aria-label': text.quantity(name), onchange: ({ target }) => set(id, target.value) });
    if (!soldOut) {
        inputs.set(id, input);
    }

    return h('li', { class: 'card' },
        photos[id] ? h('img', { src: photos[id], alt: name, width: 451, height: 600, loading: 'lazy' }) : h('span', { class: 'photo' }),
        h('h3', {}, product.name[state.language], h('small', {}, text.kinds[kind])),
        h('p', {}, h('b', {}, money(tradePrice(product, TERMS))), ` ${text.yours}`, h('small', {}, text.resale(money(retail)))),
        soldOut ? h('p', { class: 'gone' }, text.soldOut) : h('div', { class: 'count' }, step(-1, text.less, '−'), input, step(1, text.more, '+')));
}

function draw() {
    const { language, buyer } = state;
    const text = TEXTS[language];
    const money = moneyIn(language);
    const inputs = new Map();
    const madeFor = h('p', {});
    const chosenTitle = h('h2', {});
    const summary = h('p', { role: 'status' });
    const written = h('textarea', { id: 'written', rows: 12, readonly: true });
    const ready = h('div', { class: 'written' },
        h('label', { class: 'field', for: 'written' }, h('span', {}, text.preview), written),
        h('button', {
            type: 'button', class: 'pill go',
            onclick: () => navigator.clipboard.writeText(written.value).then(() => say(text.copied), () => say(text.refused)),
        }, text.copy));
    const nothing = h('p', { class: 'soft' }, text.nothing);
    const order = h('section', { class: 'order', tabindex: -1 });
    const field = (name, tag = 'input') => h('label', { class: 'field', for: `buyer-${name}` }, h('span', {}, text[name]),
        h(tag, {
            id: `buyer-${name}`, rows: tag === 'textarea' ? 3 : null, value: buyer[name],
            oninput: ({ target }) => {
                buyer[name] = target.value;
                refresh();
            },
        }));
    refresh = () => {
        const { pieces, total, missing } = tally(state.quantities, PRODUCTS, TERMS);
        inputs.forEach((input, id) => (input.value = state.quantities[id] ?? 0));
        madeFor.textContent = buyer.shop ? text.madeFor(buyer.shop) : '';
        const least = money(TERMS.minimum);
        const towards = missing ? text.missing(money(missing), least) : text.reached;
        summary.replaceChildren(h('b', {}, money(total)), ` · ${text.pieces(pieces)}`, h('small', {}, pieces ? towards : text.least(least)));
        written.value = orderText(state.quantities, buyer, PRODUCTS, TERMS, language);
        ready.hidden = !pieces;
        nothing.hidden = Boolean(pieces);
    };
    const groups = shown(linked.pick, PRODUCTS);
    chosenTitle.textContent = groups.length > 1 ? text.chosen(linked.shop) : text.all;
    const grid = (products) => h('ul', { class: 'cards' }, products.map((product) => card(product, text, money, inputs)));
    order.append(h('h2', {}, text.order), h('p', {}, text.how),
        h('div', { class: 'grid' }, field('shop'), field('person'), field('address', 'textarea'), field('note', 'textarea')), nothing, ready);
    document.documentElement.lang = language;
    page.replaceChildren(
        h('header', { class: 'head' }, h('div', { class: 'inner' },
            h('span', { class: 'logo', role: 'img', 'aria-label': 'Mossyleaf Studio' }),
            h('div', { class: 'title' }, h('h1', {}, text.title), madeFor),
            h('div', { class: 'tongue' }, choice('tongue', text.language, PAGE_LANGUAGES, language, (picked) => {
                state.language = picked;
                draw();
                document.getElementById('tongue').focus();
            })))),
        h('main', { class: 'inner' },
            h('p', { class: 'intro' }, text.intro),
            TERMS.draft ? h('p', { class: 'notice' }, text.draft) : null,
            h('div', { class: 'buttons' },
                h('button', { type: 'button', class: 'pill', onclick: () => { state.quantities = starter(linked.pick, PRODUCTS, TERMS); refresh(); } }, text.starter),
                h('button', { type: 'button', class: 'pill quiet', onclick: () => { state.quantities = {}; refresh(); } }, text.empty)),
            h('section', {}, chosenTitle, grid(groups[0])),
            groups[1] ? h('section', {}, h('h2', {}, text.rest), grid(groups[1])) : null,
            order),
        h('div', { class: 'bar' }, h('div', { class: 'inner' }, summary,
            h('button', { type: 'button', class: 'pill go', onclick: () => { order.scrollIntoView(); order.focus({ preventScroll: true }); } }, text.see))));
    refresh();
}

async function start(kept) {
    Object.assign(state, kept);
    try {
        const answer = await fetch('photos.json');
        photos = answer.ok ? await answer.json() : {};
    } catch {
        photos = {};
    }
    draw();
}

window.claude?.hot?.snapshot?.(() => state);
if (window.claude?.hot?.ready) {
    window.claude.hot.ready(start);
} else {
    start(window.claude?.hot?.data);
}
