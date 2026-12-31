import { readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { scoreEvents, scoreShops } from '../lib/score.js';

const [key, built, checks] = process.argv.slice(2);
if (!checks) {
    console.error('usage: node bin/score.js <hidden folder> <built folder> <checks.json to write>');
    process.exit(1);
}
const truth = (kind) => readdirSync(key).filter((file) => file.startsWith(`truth-${kind}`)).sort()
    .flatMap((file) => readFileSync(join(key, file), 'utf8').split('\n').filter((line) => line.trim()).map((line) => JSON.parse(line)));
const list = (kind) => JSON.parse(readFileSync(join(built, `${kind}.json`), 'utf8'));
const [events, shops] = [truth('events'), truth('shops')];
const lines = [...scoreEvents(events, list('events')), ...scoreShops(shops, list('shops'))];

writeFileSync(checks, `${JSON.stringify({
    lines, note: `${events.length} events and ${shops.length} shops looked up by separate agents, not by a person. The agents who build the lists never see them; only these totals are read.`,
}, null, 1)}\n`);
console.log(lines.map(({ label, right, of }) => `${right}/${of} ${label}`).join('\n'));
