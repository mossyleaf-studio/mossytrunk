import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { allowed, readable, siteOf } from '../lib/page.js';

const [address, ...options] = process.argv.slice(2);
if (!address || !URL.canParse(address) || !/^https?:$/.test(new URL(address).protocol)) {
    console.error('usage: node bin/read.js <https address> [--find word|word] [--long]');
    process.exit(1);
}
const wanted = options.includes('--find') ? new RegExp(options[options.indexOf('--find') + 1], 'i') : null;
const LONGEST = options.includes('--long') ? 14000 : 4500;
const PAUSE = 1500;
const REFUSALS = [401, 403, 429];
const CLOSED_FOR = 7 * 86400000;
const cache = process.env.SCOUT_CACHE || join(tmpdir(), 'scout-pages');
mkdirSync(cache, { recursive: true });
const fileOf = (key) => join(cache, createHash('sha256').update(key).digest('hex').slice(0, 24));
const wait = (time) => Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, time);

function get(target) {
    const { host } = new URL(target);
    const last = fileOf(`last ${host}`);
    if (existsSync(last)) {
        wait(Math.max(0, PAUSE - (Date.now() - statSync(last).mtimeMs)));
    }
    writeFileSync(last, host);
    const file = fileOf(target);
    const seen = execFileSync('curl', ['-sL', '--compressed', '--proto', '=http,https', '--proto-redir', '=http,https', '--max-redirs', '6', '-m', '35', '--max-filesize', '15000000',
        '-A', 'sales-scout/1.0', '-H', 'Accept-Language: fr,en;q=0.8', '-o', file, '-w', '%{http_code}\t%{content_type}\t%{url_effective}', '--', target], { encoding: 'utf8' });
    const [status, type, url] = seen.split('\t');

    return { status: Number(status), type, url, file };
}

function robotsOf({ origin }) {
    const file = fileOf(`robots ${origin}`);
    if (!existsSync(file)) {
        let rules = '';
        try {
            const answer = get(`${origin}/robots.txt`);
            rules = answer.status === 200 && !/html/.test(answer.type) ? readFileSync(answer.file, 'utf8') : '';
        } catch {
            rules = '';
        }
        writeFileSync(file, rules);
    }

    return readFileSync(file, 'utf8');
}

const closed = fileOf(`closed ${siteOf(address)}`);
if (existsSync(closed) && Date.now() - statSync(closed).mtimeMs < CLOSED_FOR) {
    console.log(`SITE CLOSED TO US: ${siteOf(address)} refused an earlier visit. Leave all its addresses alone and use another source.`);
    process.exit(0);
}
const url = new URL(address);
if (!allowed(robotsOf(url), url.pathname + url.search)) {
    console.log(`REFUSED BY THE SITE'S RULES (robots.txt): ${address}. Leave this page alone and use another source.`);
    process.exit(0);
}
let answer;
try {
    answer = get(address);
} catch (error) {
    console.log(`NOT REACHED: ${address} (curl exit ${error.status})`);
    process.exit(0);
}
if (answer.status !== 200) {
    const refused = REFUSALS.includes(answer.status);
    if (refused) {
        writeFileSync(fileOf(`closed ${siteOf(answer.url)}`), String(answer.status));
        writeFileSync(closed, String(answer.status));
    }
    console.log(`ANSWERED ${answer.status}: ${answer.url}. ${refused ? 'The site refuses automated visits: leave it alone and use another source.' : ''}`);
    process.exit(0);
}
const page = /pdf/.test(answer.type)
    ? { title: 'PDF', text: execFileSync('pdftotext', ['-layout', answer.file, '-'], { encoding: 'utf8', maxBuffer: 5e7 }).replace(/[ \t]{3,}/g, '  '), links: [] }
    : readable(readFileSync(answer.file, 'utf8'), answer.url);
const lines = page.text.split('\n');
const shown = wanted ? lines.flatMap((line, index) => (lines.slice(Math.max(0, index - 1), index + 2).some((near) => wanted.test(near)) ? [line] : [])).join('\n') : page.text;
console.log(`${answer.url}\n${page.title}\n---\n${shown.slice(0, LONGEST)}${shown.length > LONGEST ? `\n[${shown.length - LONGEST} more characters: use --find or --long]` : ''}`);
console.log(`--- links\n${page.links.slice(0, 40).join('\n')}`);
