import assert from 'node:assert/strict';
import { matchesOf, phpstanErrors, teamcityFailures } from './trunk.mjs';

assert.deepEqual(teamcityFailures([
    "##teamcity[testStarted name='testA']",
    "##teamcity[testFailed name='testA' message='Failed asserting that |'a|' is |[b|]' details=' /app/tests/ATest.php:12|n']",
    "##teamcity[testFinished name='testA']",
].join('\n')), [{ test: 'testA', message: "Failed asserting that 'a' is [b]", details: '/app/tests/ATest.php:12' }]);

assert.deepEqual(phpstanErrors(JSON.stringify({
    totals: { errors: 1, file_errors: 1 },
    files: { '/app/src/A.php': { errors: 1, messages: [{ message: 'Bad.', line: 3, identifier: 'x.y' }] } },
    errors: ['Config.'],
})), [
    { file: null, line: null, message: 'Config.' },
    { file: 'src/A.php', line: 3, message: 'Bad.', identifier: 'x.y' },
]);

assert.deepEqual(phpstanErrors(JSON.stringify({
    files: { '/app/src/A.php': { messages: [{ message: 'Unused A::b', line: 3, identifier: 'shipmonk.deadMethod' }] } },
    errors: [],
}), true), []);

assert.deepEqual(matchesOf([
    JSON.stringify({ type: 'begin', data: {} }),
    JSON.stringify({ type: 'match', data: { path: { text: 'src/A.php' }, line_number: 7, lines: { text: 'new A();\n' } } }),
].join('\n')), [{ file: 'src/A.php', line: 7, text: 'new A();' }]);

process.stdout.write('ok\n');
