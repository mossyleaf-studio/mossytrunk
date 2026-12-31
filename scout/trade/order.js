import { moneyIn, TEXTS } from './texts.js';

export const tradePrice = ({ retail }, { share }) => Math.round(retail * share);

const quantity = (value) => (Number.isInteger(value) && value > 0 ? value : 0);

const linesOf = (quantities, products) =>
    products.filter(({ id, soldOut }) => !soldOut && quantity(quantities[id])).map((product) => ({ product, count: quantities[product.id] }));

export function tally(quantities, products, terms) {
    const lines = linesOf(quantities, products);
    const total = lines.reduce((sum, { product, count }) => sum + count * tradePrice(product, terms), 0);

    return { pieces: lines.reduce((sum, { count }) => sum + count, 0), total, missing: Math.max(0, terms.minimum - total) };
}

export function shown(pick, products) {
    const chosen = products.filter(({ kind }) => pick.includes(kind));

    return chosen.length && chosen.length < products.length ? [chosen, products.filter((product) => !chosen.includes(product))] : [products];
}

export const starter = (pick, products, terms) =>
    Object.fromEntries(shown(pick, products)[0].filter(({ first, soldOut }) => first && !soldOut).map(({ id, kind }) => [id, terms.starter[kind]]));

export function orderText(quantities, { shop, person, address, note }, products, terms, language) {
    const text = TEXTS[language];
    const money = moneyIn(language);
    const line = (label, value) => `${label}${language === 'fr' ? ' :' : ':'} ${value}`;
    const lines = linesOf(quantities, products).map(({ product, count }) => {
        const price = tradePrice(product, terms);

        return `${count} × ${product.name[language]}, ${text.kinds[product.kind].toLowerCase()} [${product.id}] – ${money(price)} ${text.each} – ${money(price * count)}`;
    });

    return [
        `${text.orderFor} ${shop}`.trim(),
        [person && line('Contact', person), address && line(text.address, address)].filter(Boolean).join('\n'),
        lines.join('\n'),
        [line(text.total, money(tally(quantities, products, terms).total)), terms.draft && text.draft].filter(Boolean).join('\n'),
        note && line(text.note, note),
    ].filter(Boolean).join('\n\n');
}
