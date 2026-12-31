import { orderLink, shopMessage } from './lib/messages.js';
import { choice, h, isWeb, outside, plural } from './dom.js';
import { countryName, fact, followUp, homeList, lazyRow, listed, listTabs, markable, messagePanel, pager, placeOf, reach, sources } from './parts.js';
import { saved } from './store.js';

const PAGE = 40;
export const SHOP_STATUS = { none: 'Not started', contacted: 'Contacted', first_order: 'First order', reordered: 'Reordered', refused: 'Refused' };
const KIND = {
    creators_shop: 'creators’ shop', stationer: 'stationer', gift_shop: 'gift shop', kawaii_shop: 'kawaii shop', bookshop: 'bookshop',
    cafe_shop: 'café shop', nature_shop: 'nature shop', museum_shop: 'museum shop', other: 'shop',
};
const BUYS = { wholesale: 'Buys at wholesale price', deposit: 'Sells on consignment', rents_shelf: 'Rents a shelf to makers', unknown: 'Terms not published' };
const FITS = { all: 'Every shop found', 40: 'Possible fit or better', 60: 'Good fit or better', 80: 'Strong fit only' };

const EVERY = { search: '', country: 'all', fit: 'all', buys: 'all', state: 'all' };
export const shopFilters = { ...EVERY, fit: '40', list: 'all' };

export const fitWord = (fit) => (fit >= 80 ? 'Strong' : fit >= 60 ? 'Good' : fit >= 40 ? 'Possible' : 'Weak');
const statusOf = ({ id }) => saved.shops[id]?.status ?? 'none';

function chosen({ search, country, fit, buys, state, list }, shops) {
    const words = search.toLowerCase().split(/\s+/).filter(Boolean);

    return shops.filter((shop) => listed('shops', shop, list)
        && (fit === 'all' || shop.fit >= Number(fit))
        && (country === 'all' || shop.country === country)
        && (buys === 'all' || shop.buys === buys)
        && (state === 'all' || statusOf(shop) === state)
        && words.every((word) => [shop.name, shop.city, shop.area, shop.sells, shop.style].join(' ').toLowerCase().includes(word)))
        .sort((a, b) => b.fit - a.fit || Number(b.buys === 'wholesale') - Number(a.buys === 'wholesale') || a.name.localeCompare(b.name));
}

const instagram = (value) => (!value || isWeb(value) ? reach(value) : outside(`https://www.instagram.com/${encodeURIComponent(value.replace(/^@/, ''))}/`, `@${value.replace(/^@/, '')}`));

function detail(shop, facts, trade, repaint) {
    const link = (language) => (trade ? orderLink(trade, shop, language) : '[link to the order page]');

    return h('div', { class: 'detail' },
        h('div', {},
            h('section', {}, h('h3', {}, 'What is known'),
                h('dl', {},
                    fact('Why it fits', shop.fit_reason),
                    fact('Sells', shop.sells),
                    fact('Style', shop.style),
                    fact('Terms', shop.buys_text ?? BUYS[shop.buys]),
                    fact('Note', shop.note),
                    fact('Found in', sources(shop)))),
            followUp('shops', shop, SHOP_STATUS, repaint)),
        messagePanel(shop, 'Your message', (language) => shopMessage(shop, facts, language, link(language)),
            h('dl', {},
                fact('Contact', reach(shop.contact) ?? 'Not found yet'),
                fact('Website', reach(shop.website)),
                fact('Instagram', instagram(shop.instagram)),
                fact('Its order page', trade ? outside(link('fr'), 'Open the catalogue made for this shop') : null))));
}

const EMPTY = {
    all: 'No shop matches. Clear the search or accept a weaker fit.',
    favorite: 'No favourite here. Press the star of a shop to add it.',
    hidden: 'No hidden shop here. Press Hide on a shop to move it here.',
};

export function shopsView({ shops, facts, trade, focus, onstatus }) {
    const aimed = shops.find(({ id }) => id === focus);
    if (aimed && !chosen(shopFilters, [aimed]).length) {
        Object.assign(shopFilters, EVERY, { list: homeList('shops', aimed) });
    }
    const box = h('div', { class: 'list' });
    const body = h('div', {});
    const said = h('p', { class: 'found', role: 'status' });
    let paint = [];
    const repaint = () => {
        paint.forEach((one) => one());
        const found = chosen(shopFilters, shops).length;
        said.textContent = found ? `${plural(found, 'shop')}, best fit first` : EMPTY[shopFilters.list];
        tabs.repaint();
        onstatus();
    };
    const row = (shop) => {
        const mine = h('span', { class: 'mine' });
        const marked = markable('shops', shop, lazyRow(`shop-${shop.id}`, shop.id === focus,
            h('summary', { class: 'row shop' },
                h('b', { class: 'sum' }, fitWord(shop.fit), h('small', {}, `${shop.fit} of 100`)),
                h('span', { class: 'name' }, shop.name, h('small', {}, `${placeOf(shop)} · ${KIND[shop.kind]}`)),
                h('span', { class: 'when' }, shop.sells),
                h('span', { class: `state ${shop.buys === 'wholesale' ? 'open' : ''}` }, BUYS[shop.buys]),
                mine),
            () => detail(shop, facts, trade, repaint)), (one) => listed('shops', one, shopFilters.list), repaint);
        const paintStatus = () => {
            const status = statusOf(shop);
            mine.textContent = status === 'none' ? '' : SHOP_STATUS[status];
            mine.dataset.status = status;
        };
        paintStatus();
        paint.push(paintStatus, marked.repaint);

        return marked.item;
    };
    const list = () => {
        const found = chosen(shopFilters, shops);
        paint = [];
        box.replaceChildren(said, ...pager(found, row, PAGE, focus ? found.findIndex(({ id }) => id === focus) + 1 : 0));
        repaint();
    };
    const pick = (name) => (value) => {
        shopFilters[name] = value;
        list();
    };
    const countries = Object.fromEntries([['all', 'Every country'], ...[...new Set(shops.map(({ country }) => country))].sort().map((code) => [code, countryName(code)])]);
    const draw = () => {
        body.replaceChildren(
            h('form', { class: 'filters', onsubmit: (submit) => submit.preventDefault() },
                h('label', { class: 'field wide', for: 'search-shops' }, h('span', {}, 'Search'),
                    h('input', { id: 'search-shops', type: 'search', placeholder: 'Name, town, what it sells', value: shopFilters.search, oninput: ({ target }) => pick('search')(target.value) })),
                choice('filter-fit', 'Fit', FITS, shopFilters.fit, pick('fit')),
                choice('filter-buys', 'Terms', { all: 'Any terms', ...BUYS }, shopFilters.buys, pick('buys')),
                choice('filter-shop-country', 'Country', countries, shopFilters.country, pick('country')),
                choice('filter-state', 'Status', { all: 'Any status', ...SHOP_STATUS }, shopFilters.state, pick('state'))),
            box);
        list();
    };
    const tabs = listTabs('shops', shops, () => shopFilters.list, (picked) => {
        Object.assign(shopFilters, EVERY, { list: picked, fit: picked === 'all' ? '40' : 'all' });
        draw();
    });
    draw();

    return {
        node: h('div', {},
            h('p', { class: 'notice' }, trade
                ? ['Before your first message, share the ', outside(trade, 'trade catalogue'), ' with anyone who has the link. Until then a shop cannot open its page.']
                : 'The order page is not online yet, so the messages hold a gap in place of its link.'),
            tabs.node, body),
        repaint,
    };
}
