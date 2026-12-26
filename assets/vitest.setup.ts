import { format } from 'node:util';
import { afterAll, afterEach } from 'vitest';

const printed: string[] = [];
const levels: ('warn' | 'error')[] = ['warn', 'error'];

for (const level of levels) {
    console[level] = (...args: unknown[]) => printed.push(`console.${level}: ${format(...args)}`);
}

function failOnPrinted() {
    const messages = printed.splice(0);
    if (messages.length > 0) throw new Error(messages.join('\n'));
}

afterEach(failOnPrinted);
afterAll(failOnPrinted);
