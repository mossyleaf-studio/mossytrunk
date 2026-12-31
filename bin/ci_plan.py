#!/usr/bin/env python3
import fnmatch
import json
import os
import subprocess
import sys

APP = ["src/*", "fixtures/*", "config/*", "migrations/*", "public/*.php", "bin/console", "composer.json", "composer.lock", "symfony.lock"]
PHP = APP + ["tests/*.php"]
JS = ["assets/*", "package.json", "package-lock.json", ".npmrc", "tsconfig.json", "vite.config.*", "webpack.config.*", "composer.lock"]
PHP_LINT = PHP + ["phpstan.dist.neon", "deptrac.yaml", ".php-cs-fixer.dist.php"]
JS_LINT = JS + ["eslint.*"]
READS = {
    "cs": PHP_LINT,
    "phpstan": PHP_LINT,
    "deptrac": PHP_LINT,
    "audit-php": ["composer.lock"],
    "audit-js": ["package-lock.json"],
    "lint-js": JS_LINT,
    "crap": PHP + ["templates/*", "translations/*", "tests/Fixtures/*", "phpunit.dist.xml", ".env", ".env.test", "assets/controllers.json"],
    "test-js": JS_LINT + ["vitest.config.*", "vitest.setup.js", "tests/Fixtures/*"],
    "depcruise": JS,
    "crap-js": JS,
    "mutation-js": JS,
    "e2e": APP + JS + ["templates/*", "translations/*", "tests/Support/*", "tests/Fixtures/*", "public/*", "e2e/*", ".env", ".env.test"],
}
READ_BY_NO_TOOL = ["docs/*", "*.md", ".claude/*", "LICENSE", ".gitignore", "tests/*.py"]
LINT = {
    "cs": ("PHP-CS-Fixer", "php", "make ci-lint LINT=cs"),
    "phpstan": ("PHPStan", "php", "make ci-lint LINT=phpstan"),
    "deptrac": ("Deptrac", "php", "make ci-lint LINT=deptrac"),
    "audit-php": ("PHP audit", "php", "make ci-lint LINT=audit-php"),
    "audit-js": ("JS audit", "node", "make audit-js"),
    "lint-js": ("ESLint and typecheck", "node", "make ci-node lint-js"),
    "depcruise": ("Dependency cruiser", "node", "make ci-node depcruise"),
}
TEST = {
    "crap": ("PHPUnit", "full", "make ci-build ci-warmup && make crap"),
    "test-js": ("Vitest", "node", "make ci-node test-js"),
    "crap-js": ("Vitest and JS CRAP", "node", "make ci-node crap-js"),
    "mutation-js": ("JS mutation", "node", "make ci-node mutation-js"),
}


def matches(path, globs):
    return any(fnmatch.fnmatch(path, glob) for glob in globs)


def plan(checks, changed, extra, after=(), mutation=()):
    checks = [name for check in checks for name in (("audit-php", "audit-js") if check == "audit" else (check,))]
    reads = {check: globs + extra.get(check, []) for check, globs in READS.items()}
    known = [glob for globs in reads.values() for glob in globs] + READ_BY_NO_TOOL
    everything = not changed or not all(matches(path, known) for path in changed)

    def runs(check):
        return everything or check not in reads or any(matches(path, reads[check]) for path in changed)

    jobs = {"lint": {}, "test": {}}
    for check in filter(runs, checks):
        stage = "lint" if check in LINT else "test"
        name, stack, run = {**LINT, **TEST}.get(check, (check, "full", "make ci-build ci-warmup && make " + check))
        if check == "crap":
            run = " && ".join([run] + ["make " + target for target in after])
        jobs[stage][name] = {"id": check, "stack": stack, "run": run}
    return {
        "lint": list(jobs["lint"]),
        "test": list(jobs["test"]),
        "e2e": runs("e2e"),
        "mutation": bool(mutation) and (not changed or any(matches(path, ["src/*.php"]) for path in changed)),
        "jobs": {**jobs["lint"], **jobs["test"]},
    }


def make_variable(name):
    return subprocess.run(["make", "-s", "print-" + name], check=True, capture_output=True, text=True).stdout.split()


def changed_since(base):
    if not base:
        return None
    return subprocess.run(["git", "diff", "--name-only", "--no-renames", base, "HEAD"], check=True, capture_output=True, text=True).stdout.splitlines()


if __name__ == "__main__":
    with open("rules.json", encoding="utf-8") as handle:
        extra = json.load(handle).get("ci", {})
    changed = changed_since(sys.argv[1] if len(sys.argv) > 1 else "")
    result = plan(make_variable("CHECKS"), changed, extra, make_variable("CHECKS_AFTER"), make_variable("MUTATION"))
    for key, value in result.items():
        print("%s=%s" % (key, json.dumps(value)))
