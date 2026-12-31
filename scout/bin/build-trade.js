import { cpSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';

const [out] = process.argv.slice(2);
if (!out) {
    console.error('usage: node bin/build-trade.js <output folder>');
    process.exit(1);
}
const root = new URL('..', import.meta.url).pathname;
mkdirSync(join(out, 'lib'), { recursive: true });
cpSync(join(root, 'trade'), out, { recursive: true, filter: (path) => !path.endsWith('.test.js') });
for (const file of ['style.css', 'dom.js', 'img']) {
    cpSync(join(root, 'page', file), join(out, file), { recursive: true });
}
cpSync(join(root, 'lib/link.js'), join(out, 'lib/link.js'));
