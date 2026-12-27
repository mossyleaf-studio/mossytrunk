#!/usr/bin/env python3
import argparse
import json
import re
import shlex
import subprocess
import sys
import time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

PHP = ["docker", "compose", "exec", "-T", "php"]
PHP_ALONE = ["docker", "compose", "run", "-T", "--rm", "--no-deps", "php"]
NODE = ["docker", "compose", "run", "-T", "--rm", "--no-deps", "node", "npx"]
CONFIG = "var/check/phpunit.xml"
PROCESSES = "4"
PHP_FOLDERS = ("src/", "tests/", "fixtures/", "migrations/", "config/", "public/")
ANALYSED = ("src/", "tests/", "fixtures/")


def git(root, *args):
    return subprocess.run(["git", *args], cwd=root, check=True, capture_output=True, text=True).stdout.splitlines()


def changed_files(root, base):
    start = git(root, "merge-base", base, "HEAD")[0]
    return sorted({*git(root, "diff", "--name-only", "--diff-filter=d", start), *git(root, "ls-files", "-o", "--exclude-standard")})


def follow_file_limits(root, base="origin/main"):
    start = git(root, "merge-base", base, "HEAD")[0]
    allowed = json.loads("\n".join(git(root, "show", start + ":rules.json"))).get("fileLimits", {})
    rules = Path(root, "rules.json")
    before, opening, limits = rules.read_text().partition('"fileLimits": {')
    for path, most in allowed.items():
        lines = len(Path(root, path).read_text().splitlines()) if Path(root, path).is_file() else 0
        limits = re.sub(
            r'("%s": )(\d+)' % re.escape(path),
            lambda entry: entry[1] + str(lines if 0 < lines <= most else max(most, int(entry[2]))),
            limits,
            count=1,
        )
    rules.write_text(before + opening + limits)


def analysed(changed):
    return [path for path in changed if path.endswith(".php") and path.startswith(ANALYSED)]


def linted(changed):
    return [path for path in changed if path.startswith(("assets/", "e2e/")) and path.endswith((".js", ".ts", ".vue"))]


def scripts(changed):
    return [path for path in linted(changed) if path.startswith("assets/")]


def script_steps(changed):
    js = scripts(changed)
    typed = js or any(path.startswith("e2e/") for path in changed)
    steps = [("typecheck", NODE[:-1] + ["npm", "run", "typecheck"])] if typed else []
    return steps + ([("vitest", NODE + ["vitest", "related", "--run", *js])] if js else [])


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
    name, command = step
    started = time.monotonic()
    result = subprocess.run(command, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    passed = result.returncode == 0
    log = Path("var/check", name + ".log")
    log.parent.mkdir(parents=True, exist_ok=True)
    log.write_text(result.stdout)
    stopped = "\nstopped: " in result.stdout
    verdict = "FAILED" if not passed else "stopped" if stopped else "ok    "
    report = "%-10s %s %3ds" % (name, verdict, time.monotonic() - started)
    print(report if passed else "%s  %s  (whole output: %s)\n%s" % (report, shlex.join(command)[:300], log, "\n".join(result.stdout.splitlines()[-80:])), flush=True)
    return passed


def together(steps):
    with ThreadPoolExecutor() as pool:
        return all(list(pool.map(run, steps)))


def main():
    parser = argparse.ArgumentParser(description="Checks only what changed: its style, its types and its tests.")
    parser.add_argument("--base", default="origin/main", help="compare with this commit (the last one checked, after a fix)")
    parser.add_argument("--style", action="store_true", help="fix the style of what changed, and nothing else")
    parser.add_argument("tests", nargs="*", help="more PHPUnit files or folders to run")
    options = parser.parse_args()
    changed = changed_files(".", options.base)
    php = [path for path in changed if path.endswith(".php") and path.startswith(PHP_FOLDERS)]
    read = analysed(changed)
    js = linted(changed)
    tests = sorted({*related_tests(".", changed), *options.tests})
    print("%d files changed since %s, %d PHPUnit files to run" % (len(changed), options.base, len(tests)), flush=True)

    formatters = []
    if php:
        formatters.append(("cs-fix", (PHP_ALONE if options.style else PHP) + ["vendor/bin/php-cs-fixer", "fix", "--config=.php-cs-fixer.dist.php", "--path-mode=intersection", "--", *php]))
    if js:
        formatters.append(("eslint", NODE + ["eslint", "--fix", "--max-warnings", "0", *js]))
    quick = [("rules", ["python3", "bin/rules.py"])]
    if read:
        quick.append(("deptrac", PHP + ["vendor/bin/deptrac", "analyse", "--no-progress"]))
    passed = together(formatters)
    follow_file_limits(".")
    if options.style:
        return 0 if passed else 1
    if not (passed and together(quick)):
        print("make check: FAILED, the types and the tests did not run")
        return 1

    steps = []
    if read:
        steps.append(("phpstan", PHP + ["vendor/bin/phpstan", "analyse", "--no-progress", "--memory-limit=1G", *read]))
    steps += script_steps(changed)
    if tests:
        if any(not path.startswith("tests/Unit") for path in tests) and not run(("databases", ["make", "db-test-copies"])):
            return 1
        Path(CONFIG).write_text(phpunit_config(Path("phpunit.dist.xml").read_text(), tests))
        steps.append(("phpunit", PHP + [
            "vendor/bin/paratest", "--processes=" + PROCESSES, "--configuration=" + CONFIG, "--exclude-group=timing",
        ]))
    passed = together(steps)
    print("make check: " + ("ok" if passed else "FAILED"))
    return 0 if passed else 1


if __name__ == "__main__":
    sys.exit(main())
