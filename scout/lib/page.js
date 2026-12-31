const NAMES = ['sales-scout', 'claude-user', '*'];
const SHARED_ADDRESSES = ['gouv.fr', 'wixsite.com', 'wordpress.com', 'blogspot.com', 'canalblog.com', 'e-monsite.com', 'myshopify.com', 'google.com'];
const TRADE_WORDS = /expos|stand|candidat|inscri|createur|créateur|artisan|artist|dealer|vendor|trader|apply|application|dossier|reglement|règlement|tarif|pric|preis|aussteller|anmeld|haendler|händler|deelnem|kraam|standhouder|solicitud|expositor|espositor|billet|ticket|date|info|contact|pro\b|professionn|revendeur|wholesale|grossiste|depot|dépôt|a-propos|about/i;
const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ', euro: '€', eacute: 'é', egrave: 'è', agrave: 'à', ecirc: 'ê', ccedil: 'ç', rsquo: '’', ndash: '–', uuml: 'ü', auml: 'ä', ouml: 'ö', szlig: 'ß' };

const decoded = (text) => text.replace(/&(#x?[0-9a-f]+|\w+);/gi, (whole, code) => {
    if (!code.startsWith('#')) {
        return ENTITIES[code] ?? whole;
    }
    const point = /^#x/i.test(code) ? parseInt(code.slice(2), 16) : Number(code.slice(1));

    return point > 0 && point < 0x110000 ? String.fromCodePoint(point) : '';
});
const flat = (html) => decoded(html.replace(/<[^>]+>/g, ' ')).replace(/\s+/g, ' ').trim();

function groups(robots) {
    const found = [];
    let naming = false;
    for (const line of robots.split(/\r?\n/)) {
        const [, field, value] = /^\s*([\w-]+)\s*:\s*([^#]*)/.exec(line) ?? [];
        const key = field?.toLowerCase();
        if (key === 'user-agent') {
            if (!naming) {
                found.push({ names: [], rules: [] });
            }
            found.at(-1).names.push(value.trim().toLowerCase());
            naming = true;
        } else if ((key === 'allow' || key === 'disallow') && found.length) {
            naming = false;
            if (value.trim()) {
                found.at(-1).rules.push({ allow: key === 'allow', path: value.trim() });
            }
        }
    }

    return found;
}

const matcher = (path) => new RegExp(`^${path.replace(/[.+?^{}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*').replace(/\\?\$$/, '$')}`);

export function siteOf(address) {
    const { hostname } = new URL(address);
    const parts = hostname.split('.');
    if (SHARED_ADDRESSES.includes(parts.slice(-2).join('.'))) {
        return hostname;
    }

    return parts.slice(parts.at(-2)?.length > 3 ? -2 : -3).join('.').replace(/^www\./, '');
}

export function allowed(robots, path) {
    const all = groups(robots);
    const name = NAMES.find((candidate) => all.some(({ names }) => names.includes(candidate)));
    const rules = all.filter(({ names }) => names.includes(name)).flatMap((group) => group.rules).filter((rule) => matcher(rule.path).test(path));
    rules.sort((a, b) => b.path.length - a.path.length || Number(b.allow) - Number(a.allow));

    return rules[0]?.allow ?? true;
}

export function readable(html, address) {
    const body = html.replace(/<!--[\s\S]*?-->/g, ' ').replace(/<(script|style|noscript|svg|template)\b[\s\S]*?<\/\1>/gi, ' ');
    const links = [...body.matchAll(/<a\b[^>]*?href\s*=\s*(?:"([^"]*)"|'([^']*)')[^>]*>([\s\S]*?)<\/a>/gi)].flatMap(([, double, single, inside]) => {
        const target = decoded(double ?? single).trim();
        const label = flat(inside).slice(0, 80);
        if (/^mailto:/i.test(target)) {
            return [`${label} -> ${target.split('?')[0]}`];
        }

        return URL.canParse(target, address) && /^https?:/.test(new URL(target, address).protocol) && TRADE_WORDS.test(`${label} ${target}`)
            ? [`${label} -> ${new URL(target, address).href}`] : [];
    });

    return {
        title: flat(/<title[^>]*>([\s\S]*?)<\/title>/i.exec(html)?.[1] ?? ''),
        text: decoded(body.replace(/<head\b[\s\S]*?<\/head>/i, ' ').replace(/<\/(p|div|li|h\d|tr|section|article)>|<br\s*\/?>/gi, '\n').replace(/<[^>]+>/g, ' '))
            .split('\n').map((line) => line.replace(/\s+/g, ' ').trim()).filter(Boolean).join('\n'),
        links: [...new Set(links)],
    };
}
