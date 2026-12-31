export const BRIEF = { sales: 2300, days: 2, crowd: 5000, costRate: 0.25, urssaf: 0.128, km: 0.35, night: 75, wholesale: 0.5 };

const APPETITE = {
    convention: 1, illustration_fair: 1, creators_market: 0.8, fantasy_fair: 0.8, craft_fair: 0.6, christmas_market: 0.6, other_fair: 0.5,
};
const MOST_DAYS = 4;
const DAY_MS = 86400000;
const ROAD_DETOUR = 1.3;
const DAY_TRIP_KM = 120;
const USUAL_TOWN = 50000;

const median = (values) => {
    const sorted = values.filter(Number.isFinite).sort((a, b) => a - b);

    return sorted.length ? (sorted[(sorted.length - 1) >> 1] + sorted[sorted.length >> 1]) / 2 : null;
};

export const daysOf = ({ start, end }) => (start ? Math.round((Date.parse(end ?? start) - Date.parse(start)) / DAY_MS) + 1 : BRIEF.days);

const manned = (days) => Math.min(days, MOST_DAYS);

const scale = (kind, days, crowd) =>
    manned(days) ** 0.7 * Math.min(2.2, Math.max(0.4, (crowd / BRIEF.crowd) ** 0.35)) * (APPETITE[kind] ?? APPETITE.other_fair);

export function learn({ past = [], home = null, urssaf = BRIEF.urssaf, km = BRIEF.km, night = BRIEF.night }) {
    const told = past.filter(({ sales, days }) => sales > 0 && days > 0);
    const unit = median(told.map(({ kind, days, attendance, sales }) => sales / scale(kind, days, attendance ? attendance / days : BRIEF.crowd)));
    const costRate = median(told.filter(({ costs }) => costs !== null && costs >= 0).map(({ costs, sales }) => costs / sales));
    const perDay = median(told.map(({ sales, days }) => sales / days));

    return {
        unit: unit ?? BRIEF.sales / scale('convention', BRIEF.days, BRIEF.crowd),
        costRate: costRate ?? BRIEF.costRate,
        perDay: perDay ?? BRIEF.sales / BRIEF.days,
        from: told.length,
        home, urssaf, km, night,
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

export function forecast(event, figures, { crowd, stand }) {
    const days = daysOf(event);
    const perDayCrowd = event.attendance ? event.attendance / days : (crowd(event.kind) ?? BRIEF.crowd) * townSize(event);
    const sales = figures.unit * scale(event.kind, days, perDayCrowd);
    const kept = 1 - figures.urssaf - figures.costRate;
    const free = event.price_status === 'free';
    const standKnown = free || Number.isFinite(event.stand_price);
    const standPrice = free ? 0 : (event.stand_price ?? stand(event.kind) ?? 0);
    const placed = figures.home && Number.isFinite(event.lat);
    const km = placed ? roadKm(figures.home, event) : null;
    const travel = placed ? km * 2 * figures.km + (km > DAY_TRIP_KM ? manned(days) * figures.night : 0) : null;
    const spread = event.attendance ? 0.35 : 0.5;
    const profitOf = (sold) => sold * kept - standPrice - (travel ?? 0);
    const profit = profitOf(sales);

    return {
        days, manned: manned(days), sales, stand: standPrice, standKnown, km, travel, profit,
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
