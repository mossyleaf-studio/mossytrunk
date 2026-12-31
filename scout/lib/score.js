import { sameThing, words } from './records.js';

const GOOD_FIT = 60;
const PRICE_MARGIN = .1;

const hostOf = (address) => (URL.canParse(address ?? '') ? new URL(address).hostname.replace(/^www\./, '') : null);
const hosts = (addresses) => new Set(addresses.map(hostOf).filter(Boolean));
const line = (label, judged, note) => ({ label, right: judged.filter(Boolean).length, of: judged.length, note });

function finder(events) {
    const uses = new Map();
    for (const { website, application_url } of events) {
        for (const host of hosts([website, application_url])) {
            uses.set(host, (uses.get(host) ?? 0) + 1);
        }
    }

    return (truth) => {
        const known = hosts([...truth.sources, ...truth.application_urls]);
        const named = words(truth);

        return events.find((event) => sameThing(event, { id: null, ...truth }))
            ?? events.find((event) => event.country === truth.country
                && [...hosts([event.website, event.application_url])].some((host) => known.has(host) && uses.get(host) === 1)
                && [...words(event)].some((word) => named.has(word)));
    };
}

const dateRight = (truth, event) => (truth.date_status === 'announced' ? event.start === truth.start : event.date_status !== 'announced');

function priceRight(truth, event) {
    if (truth.stand_price_status === 'not_published') {
        return event.price_status === 'not_published';
    }

    return event.price_status !== 'not_published' && Math.abs(event.stand_price - (truth.stand_price ?? 0)) <= (truth.stand_price ?? 0) * PRICE_MARGIN;
}

const linkRight = (truth, event) => (hosts(truth.application_urls).has(hostOf(event.application_url))
    || truth.application_urls.some((address) => address.startsWith('mailto:') && event.contact?.includes(address.slice(7))));

export function scoreEvents(truths, events) {
    const find = finder(events);
    const pairs = truths.map((truth) => ({ truth, event: find(truth) }));
    const found = pairs.filter(({ event }) => event);
    const sure = found.filter(({ truth }) => truth.sure === 'yes');
    const judge = (kept, right) => sure.filter(({ truth }) => kept(truth)).map(({ truth, event }) => right(truth, event));

    return [
        line('Events of the hidden list that the scout has', pairs.map(({ event }) => event)),
        line('Next date right', judge(() => true, dateRight), 'or rightly said not announced'),
        line('Stand price right', judge(({ stand_price_status }) => stand_price_status !== 'not_found', priceRight), 'within 10 %, or rightly said not published'),
        line('Application link right', judge(({ application_urls }) => application_urls.length > 0, linkRight), 'on the right site'),
    ];
}

export function scoreShops(labels, shops) {
    const fitOf = new Map(shops.map(({ name, city, fit }) => [`${name}|${city}`, fit]));
    const judged = labels.filter(({ fits }) => fits !== 'cannot_tell')
        .map(({ name, city, fits }) => ({ fits: fits === 'yes', picked: (fitOf.get(`${name}|${city}`) ?? 0) >= GOOD_FIT }));

    return [
        line('Shops judged like the hidden label', judged.map(({ fits, picked }) => fits === picked)),
        line('Shops called a good fit that are one', judged.filter(({ picked }) => picked).map(({ fits }) => fits)),
        line('Good shops of the hidden list that the scout calls a good fit', judged.filter(({ fits }) => fits).map(({ picked }) => picked)),
    ];
}
