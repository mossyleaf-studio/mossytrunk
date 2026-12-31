#!/usr/bin/env python3
import argparse
import json
import re
import shutil
import subprocess
import sys
import time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import ci_plan
import rules

LOGS = Path("var/check")
STOPPED = 3
STAGED = "var/check/staged"
PHP = ["docker", "compose", "exec", "-T", "php"]
ONE_OFF_PHP = ["docker", "compose", "run", "-T", "--rm", "--no-deps", "--entrypoint", "php", "php"]
NODE = ["docker", "compose", "run", "-T", "--rm", "--no-deps", "node", "npx"]
CONFIG = "var/check/phpunit.xml"
STYLED = ("src/", "tests/", "fixtures/", "migrations/", "config/", "public/")
ANALYSED = ("src/", "tests/", "fixtures/")


def git(*args):
    return subprocess.run(["git", *args], check=True, capture_output=True, text=True).stdout.splitlines()


def changed_files(base):
    start = git("merge-base", base, "HEAD")[0]
    return sorted({*git("diff", "--name-only", "--no-renames", start), *git("ls-files", "-o", "--exclude-standard")})


def execute(command):
    return subprocess.run(command, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, stdin=subprocess.DEVNULL, text=True)


def run(step, execute=execute):
    name, command = step
    started = time.monotonic()
    result = execute(command)
    log = LOGS / (name + ".log")
    log.parent.mkdir(parents=True, exist_ok=True)
    log.write_text(getattr(result, "log", result.stdout))
    passed = result.returncode == 0 and not (name == "cs-fix" and "not fixed due to errors" in result.stdout)
    if name == "journeys" and result.returncode == STOPPED:
        passed = None
    status = {True: "ok    ", False: "FAILED", None: "stopped"}[passed]
    report = "%-11s %s %3ds" % (name, status, time.monotonic() - started)
    if passed is None:
        report += "  (another step failed, the journeys left were not replayed)"
    elif passed:
        report = "\n".join([report] + getattr(result, "notes", []))
    else:
        report = "%s  (whole output: %s)\n%s" % (report, log, "\n".join(result.stdout.splitlines()[-80:]))
    print(report, flush=True)
    return passed


def run_all(planned, run=run):
    def run_after(needed, step):
        if all([result.result() for result in needed]):
            return run(step)
        print("%-11s not run, a step it needs failed" % step[0], flush=True)
        return None

    results = {}
    with ThreadPoolExecutor(max_workers=len(planned)) as pool:
        for name, command, after in planned:
            results[name] = pool.submit(run_after, [results[needed] for needed in after], (name, command))
    return {name: result.result() for name, result in results.items()}


def php(changed, folders):
    return [path for path in changed if path.endswith(".php") and path.startswith(folders)]


def scripts(changed, folders):
    return [path for path in changed if path.endswith((".js", ".ts", ".vue")) and path.startswith(folders)]


def follow_file_limits(root, base="origin/main"):
    rules = Path(root, "rules.json")
    before, opening, limits = rules.read_bytes().decode().partition('"fileLimits": {')
    if not opening:
        return
    start = git("-C", str(root), "merge-base", base, "HEAD")[0]
    if not git("-C", str(root), "ls-tree", "--name-only", start, "rules.json"):
        return
    allowed = json.loads("\n".join(git("-C", str(root), "show", start + ":rules.json"))).get("fileLimits", {})
    for path, most in allowed.items():
        lines = len(Path(root, path).read_text().splitlines()) if Path(root, path).is_file() else 0
        limits = re.sub(
            r'("%s": )(\d+)' % re.escape(path),
            lambda entry: entry[1] + str(lines if 0 < lines <= most else max(most, int(entry[2]))),
            limits,
            count=1,
        )
    rules.write_bytes((before + opening + limits).encode())


def mirrored_folders(root, source):
    folders = list(Path(source).parts[1:-1])
    while any(part not in rules.LAYERS for part in folders):
        for mirror in (folders, [part for part in folders if part not in rules.LAYERS]):
            found = [str(Path(suite, *mirror)) for suite in ("tests/Unit", "tests/Functional") if any(Path(root, suite, *mirror).rglob("*Test.php"))]
            if found:
                return found
        folders.pop()
    return ["tests"]


def tests_by_source(root, changed):
    tests = {path for path in changed if path.startswith("tests/") and path.endswith("Test.php")}
    files = {str(file.relative_to(root)): set(file.read_text().splitlines()) for file in Path(root, "tests").rglob("*Test.php")}
    found = {}
    for source in php(changed, "src/"):
        imported = "use App\\%s;" % source[len("src/"):-len(".php")].replace("/", "\\")
        name = Path(source).stem + "Test.php"
        found[source] = {path for path, lines in files.items() if Path(path).name == name or imported in lines}
    return tests, found


def once(tests):
    return sorted(path for path in tests if not any(str(parent) in tests for parent in Path(path).parents))


def related_tests(root, changed):
    tests, found = tests_by_source(root, changed)
    for source, matching in found.items():
        tests.update(matching or mirrored_folders(root, source))
    if any(path.startswith("translations/") for path in changed):
        tests.add("tests/Functional")
    return once(tests)


def phpunit_config(source, tests):
    source = source.replace('bootstrap="', 'bootstrap="../../').replace('cacheDirectory="', 'cacheDirectory="../../')
    source = source.replace("<directory>src<", "<directory>../../src<")
    kind = lambda path: "file" if path.endswith(".php") else "directory"
    entries = "".join("<%s>../../%s</%s>" % (kind(path), path, kind(path)) for path in tests)
    return re.sub(r"<testsuites>.*</testsuites>", '<testsuites><testsuite name="check">%s</testsuite></testsuites>' % entries, source, flags=re.S)


def style_steps(changed, fixer):
    styled, linted = php(changed, STYLED), scripts(changed, ("assets/", "e2e/"))
    steps = []
    if styled:
        steps.append(("cs-fix", fixer + ["vendor/bin/php-cs-fixer", "fix", "--config=.php-cs-fixer.dist.php", "--path-mode=intersection", "--", *styled]))
    if linted and Path("eslint.config.js").is_file():
        steps.append(("eslint", NODE + ["eslint", "--fix", "--max-warnings", "0", *linted]))
    return steps


def unformatted_staged():
    staged = git("diff", "--cached", "--name-only", "--diff-filter=AMR")
    styled, found = php(staged, STYLED), []
    if styled:
        listed = execute(ONE_OFF_PHP + ["vendor/bin/php-cs-fixer", "list-files", "--config=.php-cs-fixer.dist.php"])
        styled = [path for path in styled if listed.returncode or "./%s'" % path in listed.stdout]
    if styled:
        shutil.rmtree(STAGED, ignore_errors=True)
        git("checkout-index", "-f", "--prefix=%s/" % STAGED, "--", *styled)
        copies = ["%s/%s" % (STAGED, path) for path in styled]
        result = execute(ONE_OFF_PHP + ["vendor/bin/php-cs-fixer", "fix", "--dry-run", "--using-cache=no", "--config=.php-cs-fixer.dist.php", "--path-mode=override", "--", *copies])
        if result.returncode:
            found = [path for path, copy in zip(styled, copies) if copy in result.stdout]
            if not found:
                print(result.stdout)
                found = styled
    if Path("eslint.config.js").is_file():
        for path in scripts(staged, ("assets/", "e2e/")):
            source = subprocess.run(["git", "show", ":" + path], check=True, capture_output=True, text=True).stdout
            command = NODE + ["--no-install", "eslint", "--stdin", "--stdin-filename", path, "--fix-dry-run", "-f", "json"]
            report = subprocess.run(command, input=source, capture_output=True, text=True).stdout
            if not report.startswith("[") or "output" in json.loads(report)[0]:
                found.append(path)
    return found


def together(steps):
    return not steps or all(run_all([(name, command, ()) for name, command in steps]).values())


def main():
    parser = argparse.ArgumentParser(description="Checks only what changed: its style, its types and its tests.")
    parser.add_argument("--base", default="origin/main", help="compare with this commit (the last one checked, after a fix)")
    parser.add_argument("--style", action="store_true", help="only fix the style, without a running stack")
    parser.add_argument("--staged", action="store_true", help="fail when a staged file is not formatted as staged")
    parser.add_argument("tests", nargs="*", help="more PHPUnit files or folders to run")
    options = parser.parse_args()
    if options.staged:
        found = unformatted_staged()
        if found:
            print("Not formatted as staged:\n%s\nRun git add on these files and commit again." % "\n".join(found))
        return 1 if found else 0
    changed = [path for path in changed_files(options.base) if Path(path).is_file()]
    if options.style:
        return 0 if together(style_steps(changed, ONE_OFF_PHP)) else 1
    styled, analysed = php(changed, STYLED), php(changed, ANALYSED)
    linted, served = scripts(changed, ("assets/", "e2e/")), scripts(changed, "assets/")
    served += [path for path in changed if path.startswith("assets/") and path.endswith(".json")]
    tests = sorted({*related_tests(".", changed), *options.tests})
    print("%d files changed since %s, %d PHPUnit files to run" % (len(changed), options.base, len(tests)), flush=True)

    style = style_steps(changed, PHP)
    quick = [("rules", ["make", "rules"])]
    if analysed:
        quick.append(("deptrac", ["make", "deptrac"]))
    passed = together(style)
    follow_file_limits(".")
    if not (passed and together(quick)):
        print("make check: FAILED, the types and the tests did not run")
        return 1

    slow = []
    if analysed:
        slow.append(("phpstan", PHP + ["vendor/bin/phpstan", "analyse", "--no-progress", "--memory-limit=1G", *analysed]))
    if linted and Path("tsconfig.json").is_file():
        slow.append(("vue-tsc", NODE + ["--no-install", "vue-tsc", "--noEmit"]))
    if served:
        slow.append(("vitest", NODE + ["vitest", "related", "--run", *served]))
    if tests:
        if any(not path.startswith("tests/Unit") for path in tests):
            if not run(("databases", ["make", *(ci_plan.make_variable("MUTATION_BEFORE") or ["db-test"])])):
                print("make check: FAILED (databases)")
                return 1
        processes = (ci_plan.make_variable("PHPUNIT_PROCESSES") or ["4"])[0]
        Path(CONFIG).parent.mkdir(parents=True, exist_ok=True)
        Path(CONFIG).write_text(phpunit_config(Path("phpunit.dist.xml").read_text(), tests))
        slow.append(("phpunit", PHP + ["vendor/bin/paratest", "--processes=" + processes, "--configuration=" + CONFIG, "--exclude-group=timing"]))
    passed = together(slow)
    print("make check: " + ("ok" if passed else "FAILED"))
    return 0 if passed else 1


if __name__ == "__main__":
    sys.exit(main())
