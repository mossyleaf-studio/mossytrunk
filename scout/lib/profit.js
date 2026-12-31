import { plain, words } from './records.js';

export const BRIEF = { sales: 2300, days: 2, crowd: 5000, costRate: 0.25, urssaf: 0.128, km: 0.35, night: 75, train: 160, ferry: 250, wholesale: 0.5 };
export const VAT = { FR: 0, BE: 0.21, CH: 0.081, DE: 0.19, ES: 0.21, GB: 0.2, IT: 0.22, LU: 0.17, NL: 0.21 };

const APPETITE = {
    convention: 1, illustration_fair: 1, creators_market: 0.8, fantasy_fair: 0.8, craft_fair: 0.6, christmas_market: 0.6, other_fair: 0.5,
};
const MOST_DAYS = 4;
const DAY_MS = 86400000;
const YEAR_DAYS = 365.25;
const SEASON_DAYS = 30;
const ROAD_DETOUR = 1.3;
const DAY_TRIP_KM = 120;
const USUAL_TOWN = 50000;
const LONDON = { lat: 51.51, lon: -0.13 };

const median = (values) => {
    const sorted = values.filter(Number.isFinite).sort((a, b) => a - b);

    return sorted.length ? (sorted[(sorted.length - 1) >> 1] + sorted[sorted.length >> 1]) / 2 : null;
};

export const daysOf = ({ start, end }) => (start ? Math.round((Date.parse(end ?? start) - Date.parse(start)) / DAY_MS) + 1 : BRIEF.days);

const manned = (days) => Math.min(days, MOST_DAYS);

const scale = (kind, days, crowd) =>
    manned(days) ** 0.7 * Math.min(2.2, Math.max(0.4, (crowd / BRIEF.crowd) ** 0.35)) * (APPETITE[kind] ?? APPETITE.other_fair);

function sameSeason(one, other) {
    const gap = (Math.abs(Date.parse(one) - Date.parse(other)) / DAY_MS) % YEAR_DAYS;

    return Math.min(gap, YEAR_DAYS - gap) < SEASON_DAYS;
}

const within = (few, many) => few.size > 0 && [...few].every((word) => many.has(word)) && (few.size > 1 || many.size === 1);

const sameName = (event, past) => within(words({ name: past.name }), new Set([...words(event), ...plain(event.city ?? '').split('-')])) || within(words(event), words({ name: past.name }));

const doneBefore = (event, told) => told.find(({ name, date }) => name && date && event.start && sameSeason(date, event.start) && sameName(event, { name })) ?? null;

export function learn({ past = [], events = [], home = null, urssaf = BRIEF.urssaf, km = BRIEF.km, night = BRIEF.night, train = BRIEF.train, ferry = BRIEF.ferry }) {
    const told = past.filter(({ sales, days }) => sales > 0 && days > 0).sort((a, b) => (b.date ?? '').localeCompare(a.date ?? ''));
    const unit = median(told.map(({ kind, days, attendance, sales }) => sales / scale(kind, days, attendance ? attendance / days : BRIEF.crowd)));
    const costRate = median(told.filter(({ costs }) => costs !== null && costs >= 0).map(({ costs, sales }) => costs / sales));
    const perDay = median(told.map(({ sales, days }) => sales / days));

    const ways = { home, km, night, train, ferry };
    const stands = events.map((event) => ({ event, been: doneBefore(event, told) })).filter(({ been }) => been?.expenses > 0)
        .map(({ event, been }) => ({ kind: event.kind, share: (been.expenses - trip(event, ways, daysOf(event)).travel) / been.sales }));

    return {
        unit: unit ?? BRIEF.sales / scale('convention', BRIEF.days, BRIEF.crowd),
        costRate: costRate ?? BRIEF.costRate,
        perDay: perDay ?? BRIEF.sales / BRIEF.days,
        from: told.length,
        standShare: Object.fromEntries(Object.keys(APPETITE).map((kind) => [kind, home ? median(stands.filter((stand) => stand.kind === kind).map(({ share }) => Math.max(0, share))) : null])),
        told, urssaf, ...ways,
    };
}

export function market(events) {
    const of = (value) => {
        const all = median(events.map(value));
        const byKind = Object.fromEntries(Object.keys(APPETITE).map((kind) => [kind, median(events.filter((event) => event.kind === kind).map(value))]));

        return (kind) => byKind[kind] ?? all;
    };

    return {
        crowd: of((event) => (event.attendance ? event.attendance / daysOf(event) : NaN)),
        stand: of((event) => event.stand_price ?? NaN),
    };
}

const radians = (degrees) => (degrees * Math.PI) / 180;

export function roadKm(from, to) {
    const half = (a, b) => Math.sin(radians(b - a) / 2) ** 2;
    const arc = half(from.lat, to.lat) + Math.cos(radians(from.lat)) * Math.cos(radians(to.lat)) * half(from.lon, to.lon);

    return 2 * 6371 * Math.asin(Math.sqrt(arc)) * ROAD_DETOUR;
}

const townSize = ({ people }) => (people ? Math.min(3, Math.max(0.3, (people / USUAL_TOWN) ** 0.4)) : 1);

const crossingOf = ({ country, area }) => (country === 'GB' ? 'train' : /^2[AB]$/.test(area ?? '') ? 'ferry' : null);

function trip(event, figures, days) {
    const crossing = crossingOf(event);
    if (!figures.home || !Number.isFinite(event.lat)) {
        return { crossing, km: null, travel: null };
    }
    const km = roadKm(crossing === 'train' ? LONDON : figures.home, event);
    const nights = crossing || km > DAY_TRIP_KM ? manned(days) : 0;

    return { crossing, km, travel: km * 2 * figures.km + nights * figures.night + (figures[crossing] ?? 0) };
}

export function forecast(event, figures, { crowd, stand }) {
    const days = daysOf(event);
    const perDayCrowd = event.attendance ? event.attendance / days : (crowd(event.kind) ?? BRIEF.crowd) * townSize(event);
    const been = doneBefore(event, figures.told);
    const sales = been?.sales ?? figures.unit * scale(event.kind, days, perDayCrowd);
    const costRate = been ? (been.costs ?? 0) / been.sales : figures.costRate;
    const vatRate = VAT[event.country] ?? 0;
    const vat = sales - sales / (1 + vatRate);
    const kept = (1 - figures.urssaf) / (1 + vatRate) - costRate;
    const free = event.price_status === 'free';
    const standKnown = free || Number.isFinite(event.stand_price);
    const { crossing, km, travel } = trip(event, figures, days);
    const paid = been?.expenses > 0 && travel !== null ? Math.max(0, been.expenses - travel) : null;
    const standShare = standKnown || paid !== null ? null : (figures.standShare[event.kind] ?? null);
    const guess = standShare === null ? stand(event.kind) : sales * standShare;
    const standPrice = free ? 0 : (event.stand_price ?? paid ?? guess ?? 0);
    const spread = event.attendance || been ? 0.35 : 0.5;
    const profitOf = (sold) => sold * kept - standPrice - (travel ?? 0);
    const profit = profitOf(sales);

    return {
        days, manned: manned(days), sales, been, goods: sales * costRate, vat, vatRate, urssaf: (sales - vat) * figures.urssaf, stand: standPrice, standKnown, standPaid: paid, standShare, crossing, km, travel, profit,
        perDay: profit / manned(days),
        low: profitOf(sales * (1 - spread)),
        high: profitOf(sales * (1 + spread)),
        standWorth: profit + standPrice,
        crowdKnown: Boolean(event.attendance),
    };
}

export function phase(event, today) {
    if (event.date_status === 'announced' && (event.end ?? event.start) < today) {
        return 'past';
    }
    if (event.date_status !== 'announced') {
        return event.application_state === 'open' ? 'open' : 'ask';
    }
    if (event.application_state === 'closed' || (event.application_closes && event.application_closes < today)) {
        return 'closed';
    }
    if (event.application_state === 'open' || (event.application_opens && event.application_opens <= today)) {
        return 'open';
    }

    return event.application_opens ? 'later' : 'ask';
}

export const shopProfit = (yearlyOrders, { urssaf, costRate }) => yearlyOrders * (1 - urssaf - costRate / BRIEF.wholesale);

export const resultOf = ({ sales, costs, expenses }, urssaf) => sales * (1 - urssaf) - (costs ?? 0) - (expenses ?? 0);

export function perDayIn(past, year, urssaf) {
    const held = past.filter(({ date, sales, days }) => date?.startsWith(year) && sales > 0 && days > 0);
    const days = held.reduce((sum, event) => sum + event.days, 0);

    return days ? held.reduce((sum, event) => sum + resultOf(event, urssaf), 0) / days : null;
}
