import { siteOf } from './page.js';

const COUNTRIES = ['FR', 'BE', 'CH', 'LU', 'DE', 'NL', 'ES', 'IT', 'GB'];
const EVENT_KINDS = ['convention', 'creators_market', 'craft_fair', 'illustration_fair', 'fantasy_fair', 'christmas_market', 'other_fair'];
const SHOP_KINDS = ['creators_shop', 'stationer', 'gift_shop', 'kawaii_shop', 'bookshop', 'cafe_shop', 'nature_shop', 'museum_shop', 'other'];
const NOT_TO_COPY = ['les-echoppes.fr', 'festivalenfrance.com', 'fetes-medievales.com', 'marques-de-france.fr', 'pabloestunefille.com'];
const WARES = ['sticker', 'print', 'keychain', 'stickersheet', 'phonestrap'];

export const plain = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const text = (value) => (typeof value === 'string' && value.trim() ? value.trim() : null);
const oneOf = (value, allowed, otherwise) => (allowed.includes(value) ? value : otherwise);
const amount = (value) => (typeof value === 'number' && Number.isFinite(value) && value >= 0 ? value : null);
const link = (value) => (typeof value === 'string' && URL.canParse(value) && /^https?:$/.test(new URL(value).protocol) ? value : null);
const links = (values) => [...new Set((Array.isArray(values) ? values : []).map(link).filter(Boolean))];
const sourcesOf = (values) => links(values).filter((source) => !NOT_TO_COPY.includes(siteOf(source)));
const day = (value) => (/^\d{4}-\d{2}-\d{2}$/.test(value ?? '') && new Date(`${value}T00:00:00Z`).toJSON()?.startsWith(value) ? value : null);
const texts = (values) => (Array.isArray(values) ? values : []).map(text).filter(Boolean);
const openings = (raw) => Object.fromEntries(Object.entries(raw).filter(([key, value]) => /^opening_[a-z]{2}$/.test(key) && text(value)));

const cityOf = (value) => (/unknown|not seen/i.test(value ?? '') ? null : text(value));
const contactOf = (value, city) => (plain(text(value) ?? '') === plain(city ?? '') ? null : text(value));

const base = (raw) => {
    const sources = sourcesOf(raw.sources);
    const name = text(raw.name);
    const city = cityOf(raw.city);

    return name && COUNTRIES.includes(raw.country) && sources.length
        ? { name, city, area: text(raw.area), country: raw.country, website: link(raw.website), contact: contactOf(raw.contact, city), sources, note: text(raw.note), drop: text(raw.drop), ...openings(raw) }
        : null;
};

export function cleanEvent(raw) {
    const common = base(raw);
    if (!common) {
        return null;
    }
    const start = day(raw.start);
    const end = start && day(raw.end) >= start ? day(raw.end) : start;
    const stand = raw.price_status === 'free' ? 0 : amount(raw.stand_price) || null;

    return {
        id: plain(`${common.name.replace(/\b20\d\d\b/g, '')} ${common.city ?? ''}`),
        ...common,
        kind: oneOf(raw.kind, EVENT_KINDS, 'other_fair'),
        venue: text(raw.venue),
        start, end,
        date_status: start ? oneOf(raw.date_status, ['announced', 'last_edition'], 'unknown') : 'unknown',
        attendance: amount(raw.attendance) || null,
        attendance_text: text(raw.attendance_text),
        stand_price: stand,
        stand_price_text: text(raw.stand_price_text),
        price_status: raw.price_status === 'free' ? 'free' : stand ? 'published' : 'not_published',
        for_creators: oneOf(raw.for_creators, ['yes', 'no'], 'unknown'),
        application_url: link(raw.application_url),
        application_opens: day(raw.application_opens),
        application_closes: day(raw.application_closes),
        application_state: oneOf(raw.application_state, ['open', 'not_open', 'closed'], 'unknown'),
        themes: texts(raw.themes),
        rules: text(raw.rules),
        checked: day(raw.checked),
    };
}

export function cleanShop(raw) {
    const common = base(raw);

    return common
        ? {
            id: plain(`${common.name} ${common.city ?? ''}`),
            ...common,
            kind: oneOf(raw.kind, SHOP_KINDS, 'other'),
            instagram: link(raw.instagram) ?? text(raw.instagram),
            sells: text(raw.sells),
            style: text(raw.style),
            buys: oneOf(raw.buys, ['wholesale', 'deposit', 'rents_shelf'], 'unknown'),
            buys_text: text(raw.buys_text),
            open_status: text(raw.open_status),
            drop: raw.open_status === 'closed' ? 'closed' : common.drop,
            fit: Math.round(Math.min(100, Math.max(0, Number(raw.fit) || 0))),
            fit_reason: text(raw.fit_reason),
            pick: texts(raw.pick).filter((ware) => WARES.includes(ware)),
            checked: day(raw.checked),
        }
        : null;
}

const known = (value) => value !== null && value !== undefined && value !== 'unknown' && value !== 'not_published' && !(Array.isArray(value) && value.length === 0);
const rank = (record) => `${record.checked ?? '0000-00-00'}|${record.date_status === 'announced' ? 1 : 0}|${record.start ?? ''}`;
const DATES = ['start', 'end', 'date_status', 'application_opens', 'application_closes', 'application_state'];

function joined(best, other) {
    const filled = Object.fromEntries(Object.entries(other).filter(([key, value]) => !known(best[key]) && known(value) && key !== 'drop' && !(DATES.includes(key) && best.start)));

    return { ...best, ...filled, sources: [...new Set([...best.sources, ...other.sources])] };
}

const sameEdition = (one, other) =>
    one.drop || other.drop || one.date_status !== 'announced' || other.date_status !== 'announced' || Math.abs(Date.parse(one.start) - Date.parse(other.start)) < 15 * 86400000;

const COMMON_WORDS = new Set(['de', 'du', 'des', 'la', 'le', 'les', 'l', 'd', 'the', 'of', 'et', 'and', 'a', 'au', 'aux', 'en', 'in', 'edition', 'marche', 'salon', 'festival', 'market', 'fair', 'foire', 'convention', 'noel']);
export const words = (record) => new Set(plain(record.name.replace(/\b20\d\d\b/g, '')).split('-').filter((word) => word.length > 1 && !COMMON_WORDS.has(word) && !plain(record.city ?? '').split('-').includes(word)));

export function sameThing(one, other) {
    if (one.id === other.id) {
        return true;
    }
    if (one.country !== other.country || plain(one.city ?? '') !== plain(other.city ?? '')) {
        return false;
    }
    const [few, many] = [words(one), words(other)].sort((a, b) => a.size - b.size);

    return few.size > 0 && [...few].every((word) => many.has(word)) && (few.size > 1 || many.size === 1);
}

export function cleanAll(raw, clean) {
    const corrections = raw.filter(({ wrong }) => wrong).map((record) => ({ about: clean(record), wrong: Object.entries(record.wrong) })).filter(({ about }) => about);

    return raw.map((record) => {
        const cleaned = clean(record);
        const wrong = corrections.filter(({ about }) => cleaned && sameThing(about, cleaned)).flatMap((correction) => correction.wrong).filter(([key, value]) => cleaned[key] === value);

        return wrong.length ? clean({ ...record, ...Object.fromEntries(wrong.map(([key]) => [key, null])) }) : cleaned;
    }).filter(Boolean);
}

export function merge(records) {
    const kept = [];
    for (const record of records.toReversed().sort((a, b) => rank(b).localeCompare(rank(a)))) {
        const index = kept.findIndex((other) => sameThing(other, record) && sameEdition(other, record));
        if (index >= 0) {
            kept[index] = joined(kept[index], record);
        } else {
            kept.push(record);
        }
    }
    const taken = new Set();

    return kept.filter(({ drop }) => !drop).sort((a, b) => (a.start ?? '').localeCompare(b.start ?? '')).map(({ drop, ...record }) => {
        const id = taken.has(record.id) ? `${record.id}-${record.start?.slice(0, 7) ?? taken.size}` : record.id;
        taken.add(id);

        return { ...record, id };
    });
}

export function keepIds(records, previous) {
    const free = new Set(previous);
    const named = records.map((record) => {
        const same = [...free].find((other) => sameThing(other, record) && sameEdition(other, record));
        free.delete(same);

        return { ...record, id: same?.id ?? record.id, kept: Boolean(same) };
    });
    const taken = new Set(named.filter(({ kept }) => kept).map(({ id }) => id));

    return named.map(({ kept, ...record }) => {
        let { id } = record;
        for (let copy = 2; !kept && taken.has(id); copy++) {
            id = `${record.id}-${copy}`;
        }
        taken.add(id);

        return { ...record, id };
    });
}

const OTHER_NAMES = {
    ghent: 'gent', lucerne: 'luzern', antwerp: 'antwerpen', bruxelles: 'brussels', munchen: 'munich', geneva: 'geneve', padua: 'padova',
    'vitoria-gasteiz': 'gasteiz', 'donostia-san-sebastian': 'donostia', 'san-sebastian': 'donostia',
    'st-ouen-sur-seine': 'st-ouen', 'cherbourg-en-cotentin': 'cherbourg-octeville', cherbourg: 'cherbourg-octeville',
    'valence-d-agen': 'valence', 'ingrandes-sur-loire': 'ingrandes-le-fresne-sur-loire', montrichard: 'montrichard-val-de-cher',
    chalmazel: 'chalmazel-jeansagniere', 'colmars-les-alpes': 'colmars', laissac: 'laissac-severac-l-eglise', kaysersberg: 'kaysersberg-vignoble',
    'les-mathes-la-palmyre': 'les-mathes', trentemoult: 'reze', 'port-leucate': 'leucate', 'paris-15e': 'paris',
    'lamballe-armor': 'lamballe', 'perigny-sur-yerres': 'perigny', 'evry-courcouronnes': 'evry',
};
export const VILLAGE = 1000;
export const townName = (town) => {
    const name = plain(town.replace(/\(.*?\)|\/.*$/g, '')).replace(/\bsaint(e?)\b/g, 'st$1');

    return OTHER_NAMES[name] ?? name;
};
const townKey = (country, town, area = '') => `${country}${area}/${townName(town)}`;

export function place(records, towns) {
    const byName = new Map();
    for (const town of towns) {
        for (const name of [town.name, ...town.altName.split(',')].filter(Boolean)) {
            const key = townKey(town.country, name, town.area);
            if (!byName.has(key) || byName.get(key).population < town.population) {
                byName.set(key, town);
            }
        }
    }
    const located = records.map((record) => {
        const town = byName.get(townKey(record.country, record.city ?? '', record.area ?? '')) ?? byName.get(townKey(record.country, record.city ?? ''));
        const [lon, lat] = town?.loc.coordinates ?? [null, null];

        return { ...record, lat, lon, people: town ? town.population || null : record.city && VILLAGE };
    });

    return located.map((record) => {
        const neighbour = record.lat === null && record.area && located.find(({ lat, area, country }) => lat !== null && area === record.area && country === record.country);

        return neighbour ? { ...record, lat: neighbour.lat, lon: neighbour.lon, near: true } : record;
    });
}
