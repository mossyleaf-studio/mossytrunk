import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { mkdtempSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { promisify } from 'node:util';

const READER = new URL('read.js', import.meta.url).pathname;

test('a site that answers "too many visits" is not visited again', async () => {
    const visits = [];
    const server = createServer(({ url }, response) => {
        visits.push(url);
        response.writeHead(url === '/robots.txt' ? 404 : 429).end();
    }).listen(0, '127.0.0.1');
    await new Promise((ready) => server.once('listening', ready));
    const env = { ...process.env, SCOUT_CACHE: mkdtempSync(join(tmpdir(), 'scout-test-')), NO_PROXY: '127.0.0.1', no_proxy: '127.0.0.1' };
    const read = async (path) => (await promisify(execFile)(process.execPath, [READER, `http://127.0.0.1:${server.address().port}${path}`], { env })).stdout;
    try {
        assert.match(await read('/one'), /^ANSWERED 429/);
        assert.match(await read('/two'), /^SITE CLOSED TO US/);
        assert.deepEqual(visits, ['/robots.txt', '/one']);
    } finally {
        server.close();
    }
});
