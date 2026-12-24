---
name: code-mode
description: Answer a MossyTrunk question that needs several searches, SQL reads, console commands, PHPStan or PHPUnit runs by writing one Node script that runs them in parallel and prints only the answer, so raw outputs never enter the context. Use when a task would otherwise take many tool calls whose outputs are mostly noise (find every handler that…, which tables hold…, run these tests and show only the failures, PHPStan errors in these folders), not for reading one file you are about to edit.
---

# Code mode

Write one script, run it once and print only what you need. Run it from the root of the checkout whose Docker stack is up (`make up`). The `php` container mounts that checkout, so PHPStan and PHPUnit read its files, not a worktree's:

```bash
node --input-type=module <<'EOF'
import { rg, read, sql, console as sf, phpstan, phpunit, sh } from './.claude/skills/code-mode/trunk.mjs';

const [commits, tables, errors, tests] = await Promise.all([
    rg('->saveChanges\\(\\)', { path: 'src', glob: '*Handler.php' }),
    sql("select table_name from information_schema.tables where table_schema = 'public'"),
    phpstan('src/Order', 'src/Stock'),
    phpunit('--filter', 'OrderTest'),
]);
console.log(commits.length, 'handlers commit');
console.log(errors.map((e) => `${e.file}:${e.line} ${e.message}`).join('\n'));
console.log(tests.passed ? 'tests pass' : tests.failures.map((f) => `${f.test}: ${f.message}`).join('\n'));
EOF
```

| Function | Returns |
|---|---|
| `rg(pattern, { path, glob })` | `[{ file, line, text }]`, ripgrep regex |
| `read(file, from, to)` | the lines from `from` to `to` (1-based, inclusive) |
| `sql(query)` | rows as objects, from the dev database, in a read-only transaction (a write fails) |
| `console(...args)` | `{ code, out, err }` of `bin/console` in the `php` container |
| `phpstan(...paths)` | `[{ file, line, message, identifier }]`, empty when clean; with `paths`, no unused-method report (`shipmonk.deadMethod`), since callers may be outside them |
| `phpunit(...args)` | `{ passed, failures: [{ test, message, details }], err }` against the test database (`make db-test` first after a migration) |
| `sh(command, args)` | `{ code, out, err }` of any command, without a shell |

- Print counts, file:line lists and the lines you will act on, never whole outputs. Bash cuts long output anyway, and what it cuts is lost.
- Two `phpunit` calls share the test database: run them one after the other, not in the same `Promise.all`.
- A failing `rg`, `sql` or `phpstan` call throws with the command's error. Fix the script and run it again.
- `node .claude/skills/code-mode/check.mjs` checks the output parsers.
