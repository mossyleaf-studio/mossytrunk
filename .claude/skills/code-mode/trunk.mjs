import { execFile } from 'node:child_process';
import { readFile } from 'node:fs/promises';
import { promisify } from 'node:util';

const run = promisify(execFile);
const database = process.env.POSTGRES_USER ?? 'app';

export async function sh(command, args = []) {
    try {
        const { stdout, stderr } = await run(command, args, { maxBuffer: 256 * 1024 * 1024 });
        return { code: 0, out: stdout, err: stderr };
    } catch (failure) {
        if (typeof failure.code !== 'number') throw failure;
        return { code: failure.code, out: failure.stdout, err: failure.stderr };
    }
}

async function succeed(command, args) {
    const result = await sh(command, args);
    if (result.code !== 0) throw new Error(`${command} ${args.join(' ')} exited ${result.code}: ${result.err || result.out}`);
    return result.out;
}

const exec = (service, args) => ['compose', 'exec', '-T', service, ...args];

export async function rg(pattern, { path = '.', glob } = {}) {
    const result = await sh('rg', ['--json', ...(glob ? ['-g', glob] : []), '--', pattern, path]);
    if (result.code > 1) throw new Error(result.err);
    return matchesOf(result.out);
}

export function matchesOf(json) {
    return json.split('\n').filter(Boolean).map((line) => JSON.parse(line))
        .filter((event) => event.type === 'match')
        .map(({ data }) => ({ file: data.path.text, line: data.line_number, text: data.lines.text.trimEnd() }));
}

export async function read(file, from = 1, to = Infinity) {
    return (await readFile(file, 'utf8')).split('\n').slice(from - 1, to);
}

export async function sql(query) {
    const select = `SELECT coalesce(json_agg(r), '[]') FROM (${query.trim().replace(/;$/, '')}) r`;
    return JSON.parse(await succeed('docker', exec('database', [
        'psql', '-U', database, '-d', database, '-qAt', '-v', 'ON_ERROR_STOP=1',
        '-c', 'SET default_transaction_read_only = on', '-c', select,
    ])));
}

export function console(...args) {
    return sh('docker', exec('php', ['php', 'bin/console', '--no-interaction', ...args]));
}

export async function phpstan(...paths) {
    const result = await sh('docker', exec('php', [
        'vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G', '--error-format=json', ...paths,
    ]));
    if (result.code > 1) throw new Error(result.err || result.out);
    return phpstanErrors(result.out, paths.length > 0);
}

export function phpstanErrors(json, partial = false) {
    const report = JSON.parse(json);
    return [
        ...report.errors.map((message) => ({ file: null, line: null, message })),
        ...Object.entries(report.files).flatMap(([file, { messages }]) => messages.map(({ line, message, identifier }) => ({
            file: file.replace(/^\/app\//, ''), line, message, identifier,
        }))),
    ].filter(({ identifier }) => !partial || identifier !== 'shipmonk.deadMethod');
}

export async function phpunit(...args) {
    const result = await sh('docker', exec('php', ['php', 'bin/phpunit', '--teamcity', ...args]));
    return { passed: result.code === 0, failures: teamcityFailures(result.out), err: result.err };
}

export function teamcityFailures(output) {
    return [...output.matchAll(/^##teamcity\[testFailed (.*)\]$/gm)].map(([, attributes]) => {
        const values = Object.fromEntries([...attributes.matchAll(/(\w+)='((?:\|.|[^'|])*)'/g)]
            .map(([, name, value]) => [name, value.replace(/\|(.)/g, (_, c) => ({ n: '\n', r: '\r' })[c] ?? c)]));
        return { test: values.name, message: values.message, details: values.details?.trim() };
    });
}
