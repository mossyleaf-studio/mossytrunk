import { format } from 'node:util';
import { afterAll, afterEach } from 'vitest';

const printed = [];

for (const level of ['warn', 'error']) {
    console[level] = (...args) => printed.push(`console.${level}: ${format(...args)}`);
}

function failOnPrinted() {
    const messages = printed.splice(0);
    if (messages.length > 0) throw new Error(messages.join('\n'));
}

afterEach(failOnPrinted);
afterAll(failOnPrinted);
