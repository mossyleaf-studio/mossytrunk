import { existsSync, readFileSync, readdirSync, writeFileSync, mkdirSync, cpSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { cleanAll, cleanEvent, cleanShop, keepIds, merge, place, VILLAGE } from '../lib/records.js';

const [collected, out, townsPackage] = process.argv.slice(2);
if (!collected || !out) {
    console.error('usage: node bin/build.js <collected folder> <output folder> [folder of all-the-cities]');
    process.exit(1);
}
const root = new URL('..', import.meta.url).pathname;
const listed = (file) => (existsSync(join(collected, file)) ? JSON.parse(readFileSync(join(collected, file), 'utf8')) : []);
const towns = townsPackage ? createRequire(join(townsPackage, 'x.js'))(townsPackage) : [];
const places = [
    ...towns,
    ...listed('communes.json').map(({ nom, codeDepartement, population, centre }) => ({ country: 'FR', area: codeDepartement, name: nom, altName: '', population: population || VILLAGE, loc: centre })),
    ...listed('places.json').map((town) => ({ altName: '', population: VILLAGE, ...town })),
];
const HOMES = ['FR', 'BE', 'CH', 'LU'];
const SMALLEST_HOME = 3000;
const today = new Date().toISOString().slice(0, 10);

const read = (kind, clean) => {
    const raw = readdirSync(join(collected, kind)).filter((file) => file.endsWith('.jsonl')).sort()
        .flatMap((file) => readFileSync(join(collected, kind, file), 'utf8').split('\n').filter((line) => line.trim()).map((line) => JSON.parse(line)));
    const cleaned = cleanAll(raw, clean);
    const before = join(out, `${kind}.json`);
    const merged = place(keepIds(merge(cleaned), existsSync(before) ? JSON.parse(readFileSync(before, 'utf8')) : []), places);
    console.log(`${kind}: ${raw.length} read, ${raw.length - cleaned.length} dropped, ${merged.length} kept, ${merged.filter(({ lat }) => lat === null).length} not placed, town not found: ${merged.filter(({ near }) => near).map(({ city, area }) => `${city} (${area})`).join(', ') || 'none'}`);

    return merged;
};
const write = (name, rows) => writeFileSync(join(out, name), `[\n${rows.map((row) => JSON.stringify(row)).join(',\n')}\n]\n`);

mkdirSync(out, { recursive: true });
cpSync(join(root, 'page'), out, { recursive: true });
cpSync(join(root, 'lib'), join(out, 'lib'), { recursive: true, filter: (path) => !path.endsWith('.test.js') });
write('events.json', read('events', cleanEvent));
write('shops.json', read('shops', cleanShop));
write('towns.json', towns.filter(({ country, population }) => HOMES.includes(country) && population >= SMALLEST_HOME)
    .sort((a, b) => b.population - a.population)
    .map(({ name, loc: { coordinates: [lon, lat] } }) => ({ name, lat, lon })));
const checks = join(collected, 'checks.json');
writeFileSync(join(out, 'about.json'), `${JSON.stringify({
    built: today, trade: process.env.TRADE_URL || null, checks: existsSync(checks) ? JSON.parse(readFileSync(checks, 'utf8')) : null,
})}\n`);
