#!/usr/bin/env python3
import argparse
import re
import shlex
import subprocess
import sys
import time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

PHP = ["docker", "compose", "exec", "-T", "php"]
NODE = ["docker", "compose", "run", "-T", "--rm", "--no-deps", "node", "npx"]
CONFIG = "var/check/phpunit.xml"
COVERAGE = "var/coverage"
PROCESSES = "4"
PHP_FOLDERS = ("src/", "tests/", "fixtures/", "migrations/", "config/", "public/")
ANALYSED = ("src/", "tests/", "fixtures/")


def git(root, *args):
    return subprocess.run(["git", *args], cwd=root, check=True, capture_output=True, text=True).stdout.splitlines()


def changed_files(root, base):
    start = git(root, "merge-base", base, "HEAD")[0]
    return sorted({*git(root, "diff", "--name-only", "--diff-filter=d", start), *git(root, "ls-files", "-o", "--exclude-standard")})


def php_name(path):
    return "App\\" + path[len("src/"):-len(".php")].replace("/", "\\")


def related_tests(root, changed):
    sources = [path for path in changed if path.startswith("src/") and path.endswith(".php")]
    imports = {"use %s;" % php_name(path) for path in sources}
    names = {Path(path).stem + "Test.php" for path in sources}
    tests = {path for path in changed if path.startswith("tests/") and path.endswith("Test.php")}
    for file in Path(root, "tests").rglob("*Test.php"):
        if file.name in names or imports & set(file.read_text().splitlines()):
            tests.add(str(file.relative_to(root)))
    return sorted(tests)


def phpunit_config(source, tests):
    source = source.replace('bootstrap="', 'bootstrap="../../').replace('cacheDirectory="', 'cacheDirectory="../../')
    source = source.replace("<directory>src<", "<directory>../../src<")
    kind = lambda path: "file" if path.endswith(".php") else "directory"
    entries = "".join("<%s>../../%s</%s>" % (kind(path), path, kind(path)) for path in tests)
    return re.sub(r"<testsuites>.*</testsuites>", '<testsuites><testsuite name="check">%s</testsuite></testsuites>' % entries, source, flags=re.S)


def run(step):
    name, command, stdin = step
    started = time.monotonic()
    result = subprocess.run(command, input=stdin, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    passed = result.returncode == 0
    report = "%-10s %s %3ds" % (name, "ok    " if passed else "FAILED", time.monotonic() - started)
    print(report if passed else "%s  %s\n%s" % (report, shlex.join(command)[:300], "\n".join(result.stdout.splitlines()[-80:])), flush=True)
    return passed


def together(steps):
    with ThreadPoolExecutor() as pool:
        return all(list(pool.map(run, steps)))


def main():
    parser = argparse.ArgumentParser(description="Checks only what changed: its style, its types, its tests and its mutants.")
    parser.add_argument("--base", default="origin/main", help="compare with this commit (the last one checked, after a fix)")
    parser.add_argument("tests", nargs="*", help="more PHPUnit files or folders, for lines no related test reaches")
    options = parser.parse_args()
    changed = changed_files(".", options.base)
    php = [path for path in changed if path.endswith(".php") and path.startswith(PHP_FOLDERS)]
    analysed = [path for path in php if path.startswith(ANALYSED)]
    js = [path for path in changed if path.startswith("assets/") and path.endswith((".js", ".ts", ".vue"))]
    tests = sorted({*related_tests(".", changed), *options.tests})
    print("%d files changed since %s, %d PHPUnit files to run" % (len(changed), options.base, len(tests)), flush=True)

    formatters = []
    if php:
        formatters.append(("cs-fix", PHP + ["vendor/bin/php-cs-fixer", "fix", "--config=.php-cs-fixer.dist.php", "--path-mode=intersection", "--", *php], None))
    if js:
        formatters.append(("eslint", NODE + ["eslint", "--fix", "--max-warnings", "0", *js], None))
    passed = together(formatters)

    steps = [("rules", ["python3", "bin/rules.py"], None)]
    if analysed:
        steps.append(("deptrac", PHP + ["vendor/bin/deptrac", "analyse", "--no-progress"], None))
        steps.append(("phpstan", PHP + ["vendor/bin/phpstan", "analyse", "--no-progress", "--memory-limit=1G", *analysed], None))
    if js:
        steps.append(("typecheck", NODE + ["vue-tsc", "--noEmit"], None))
        steps.append(("vitest", NODE + ["vitest", "related", "--run", *js], None))
    if tests:
        if any(not path.startswith("tests/Unit") for path in tests) and not run(("databases", ["make", "db-test-copies"], None)):
            return 1
        Path(CONFIG).parent.mkdir(parents=True, exist_ok=True)
        Path(CONFIG).write_text(phpunit_config(Path("phpunit.dist.xml").read_text(), tests))
        steps.append(("phpunit", PHP + [
            "php", "-d", "pcov.enabled=1", "vendor/bin/paratest", "--processes=" + PROCESSES, "--passthru-php=-d pcov.enabled=1",
            "--configuration=" + CONFIG, "--coverage-xml=%s/coverage-xml" % COVERAGE, "--log-junit=%s/junit.xml" % COVERAGE, "--exclude-group=timing",
        ], None))
    passed = together(steps) and passed

    if passed and any(path.startswith("src/") for path in php):
        lines = subprocess.run(["bin/changed-lines", options.base], capture_output=True, text=True)
        if lines.returncode:
            print(lines.stderr, end="")
            return 1
        if not tests:
            print("No PHPUnit test names the changed classes: write one, or pass the test that reaches them.")
            return 1
        passed = run(("mutation", PHP + ["bin/mutation-changed", PROCESSES], lines.stdout))
    print("make check: " + ("ok" if passed else "FAILED"))
    return 0 if passed else 1


if __name__ == "__main__":
    sys.exit(main())
