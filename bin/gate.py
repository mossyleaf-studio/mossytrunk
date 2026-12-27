#!/usr/bin/env python3
import hashlib
import json
import subprocess
import sys
from concurrent.futures import ThreadPoolExecutor
from datetime import date
from pathlib import Path

import check

COVERAGE = "--coverage-crap4j var/coverage/crap4j.xml --coverage-xml var/coverage/coverage-xml --log-junit var/coverage/junit.xml"
PHPUNIT = "env APP_DEBUG=0 php vendor/bin/paratest --functional --processes=6 --configuration=%s" % check.CONFIG
COVERED_PHPUNIT = PHPUNIT.replace(" php ", " php -d pcov.enabled=1 ") + " --passthru-php='-d pcov.enabled=1'"
LOCKS = ("composer.lock", "package-lock.json")
ASSETS = ("assets/", "webpack.config.js", "package.json", "package-lock.json")
STOP = Path("var/check/stop")
PASSED = Path("var/check/passed.json")
INSTALLED = ("vendor/composer/installed.json", "node_modules/.package-lock.json")
NEVER_REUSED = ("audit",)
COMPARES_WITH_BASE = ("rules", "mutants")
RUNS_PHPUNIT = ("phpunit", "crap", "mutants")
ONLY_THE_RULES_READ = ("docs/", "graft/", ".github/", "README.md", "CLAUDE.md", "AGENTS.md", "LICENSE", "tests/test_")
FRONT_DOES_NOT_READ = ONLY_THE_RULES_READ + ("src/", "tests/Unit/", "tests/Functional/", "fixtures/", "migrations/", "config/", "templates/", "translations/", "deploy/", ".claude/")
PHP_DOES_NOT_READ = ONLY_THE_RULES_READ + ("assets/vue/", "assets/styles/", "e2e/", ".claude/")
NOT_READ = {
    **dict.fromkeys(("deptrac", "phpstan", "phpunit", "crap", "mutants"), PHP_DOES_NOT_READ),
    **dict.fromkeys(("typecheck", "vitest", "assets"), FRONT_DOES_NOT_READ),
    "e2e": ONLY_THE_RULES_READ + ("tests/Unit/", "tests/Functional/", ".claude/"),
    "journeys": ONLY_THE_RULES_READ + ("tests/Unit/", "tests/Functional/"),
}
JOURNEYS = ".claude/skills/verify-mossytrunk/steps/"
LAYOUT_CHECK = ("e2e/tests/support/layout.ts", "e2e/tests/support/layout-known.json", "e2e/tests/support/measure.ts", "e2e/tests/layout.spec.ts")
LAYOUT_SPECS = ("tests/layout.spec.ts", "tests/layout-measure.spec.ts")
INVARIANTS = (
    "src/Stock/Domain/",
    "src/Stock/Application/",
    "src/Order/Domain/",
    "src/Order/Application/",
    "src/Purchasing/Domain/",
    "src/Purchasing/Application/",
    "src/Discount/Domain/",
    "src/Product/Application/MoveVariant/",
    "src/Product/Application/Variants/",
    "src/Product/Application/UpdateCategory/",
    "src/Product/Application/UpdateProduct/",
    "src/Product/Application/BatchUpdateProducts/",
    "src/Product/Application/OfferedVariants.php",
    "src/Product/Application/CategoryFormats.php",
    "src/Product/Domain/",
    "src/Product/Infrastructure/Persistence/Doctrine/DoctrineVariantRelabelling.php",
    "src/Shared/Domain/VariantLabel.php",
    "src/Design/Application/AddDesignVariant/",
    "src/Design/Application/RenameDesignVariant/",
    "src/Design/Application/RemoveDesignVariant/",
    "src/Integration/Application/ImportSales/",
    "src/Shared/Infrastructure/Persistence/Doctrine/",
    "migrations/",
)

BUILT_OR_BROWSED = ("assets", "e2e", "journeys")
INVARIANTS_READ = INVARIANTS + (
    ".claude/skills/verify-mossytrunk-invariants/",
    "config/",
    "docker/",
    "Dockerfile",
    "compose",
    "composer",
    "vendor/",
)


def contents(root):
    files = [path for path in check.git(root, "ls-files", "-co", "--exclude-standard") if Path(root, path).is_file()]
    files += [path for path in INSTALLED if Path(root, path).is_file()]
    hashes = subprocess.run(["git", "hash-object", "--stdin-paths"], cwd=root, input="\n".join(files), check=True, capture_output=True, text=True)
    return dict(zip(files, hashes.stdout.split()))


def is_unit_test(path):
    return path.startswith("assets/") and ".test." in path


def reads(name, path):
    if name in BUILT_OR_BROWSED and is_unit_test(path):
        return False
    if name == "invariants":
        return path.startswith(INVARIANTS_READ)
    return not path.startswith(NOT_READ.get(name, ()))


def fingerprint(step, files, around):
    name, command, _ = step
    read = sorted((path, digest) for path, digest in files.items() if reads(name, path))
    return hashlib.sha256(json.dumps([command, read, around(name)]).encode()).hexdigest()


def left_to_run(planned, prints, passed):
    left = {name for name, _, _ in planned if name in NEVER_REUSED or passed.get(name) != prints[name]}
    if left & {"crap", "mutants"}:
        left.add("phpunit")
    return [(name, command, tuple(needed for needed in after if needed in left)) for name, command, after in planned if name in left]


def surroundings(base, tests):
    image = subprocess.run(["docker", "image", "inspect", "-f", "{{.Id}}", "mossytrunk-dev"], capture_output=True, text=True).stdout.strip()
    always = [image, date.today().isoformat()]
    start = check.git(".", "merge-base", base, "HEAD")[0]
    return lambda name: always + [start] * (name in COMPARES_WITH_BASE) + tests * (name in RUNS_PHPUNIT)


def sources_of(changed):
    return [path for path in changed if path.startswith("src/") and path.endswith(".php")]


def tests_of(root, changed):
    sources = sources_of(changed)
    folders = {Path(root, "tests", suite, path.split("/")[1]) for path in sources for suite in ("Unit", "Functional")}
    own = {str(test.relative_to(root)) for folder in folders for test in folder.rglob("*Test.php")}
    return sorted(own | set(check.related_tests(root, changed))) or (["tests"] if sources else [])


def steps(changed, tests):
    sources = sources_of(changed)
    planned = [("rules", ["make", "rules"], ())]
    if sources:
        planned.append(("deptrac", ["make", "deptrac"], ()))
    if check.analysed(changed):
        planned.append(("phpstan", ["make", "phpstan"], ()))
    if tests:
        command, reports = (COVERED_PHPUNIT, COVERAGE + " ") if sources else (PHPUNIT, "")
        planned.append(("phpunit", ["make", "test", "PHPUNIT=" + command, "PHPUNIT_ARGS=" + reports + "--exclude-group timing"], ()))
    if sources:
        planned.append(("crap", ["python3", "bin/crap_changed.py", *sources], ("phpunit",)))
        planned.append(("mutants", ["make", "mutation-changed", "COVERED=1"], ("phpunit", "phpstan")))
    planned += [(name, command, ()) for name, command in check.script_steps(changed)]
    if any(path in LOCKS for path in changed):
        planned.append(("audit", ["make", "audit"], ()))
    specs = [path[len("e2e/"):] for path in changed if path.startswith("e2e/tests/") and path.endswith(".spec.ts")]
    served = [path for path in changed if not is_unit_test(path)]
    if any(path.startswith("assets/") or path in LAYOUT_CHECK for path in served):
        layout = LAYOUT_SPECS if any(path in LAYOUT_CHECK for path in changed) else LAYOUT_SPECS[:1]
        specs += [spec for spec in layout if spec not in specs]
    if specs:
        planned.append(("e2e", ["make", "e2e", "PLAYWRIGHT_ARGS=" + " ".join(specs)], ()))
    elif any(path.startswith(ASSETS) for path in served):
        planned.append(("assets", ["make", "assets-e2e"], ()))
    journeys = [path for path in changed if path.startswith(JOURNEYS)]
    if journeys:
        planned.append(("journeys", ["make", "journeys", "JOURNEYS=" + " ".join(journeys), "STOP=%s" % STOP], ()))
    if any(path.startswith(INVARIANTS) for path in changed):
        planned.append(("invariants", ["make", "invariants"], ()))
    return planned


def run_step(step):
    passed = check.run(step)
    if not passed:
        STOP.touch()
    return passed


def run_all(planned, run=run_step):
    def run_after(needed, step):
        if all([result.result() for result in needed]):
            return run(step)
        print("%-10s not run, a step it needs failed" % step[0], flush=True)
        return None

    results = {}
    with ThreadPoolExecutor(max_workers=len(planned)) as pool:
        for name, command, after in planned:
            results[name] = pool.submit(run_after, [results[needed] for needed in after], (name, command))
    return {name: result.result() for name, result in results.items()}


def was_stopped(name):
    log = Path("var/check", name + ".log")
    return log.is_file() and "\nstopped: " in "\n" + log.read_text()


def start_stack(tests):
    subprocess.run(["bin/qa-source", "up"], check=True)
    config = check.phpunit_config(Path("phpunit.dist.xml").read_text(), tests)
    subprocess.run([*check.PHP, "sh", "-c", "mkdir -p var/check && cat > " + check.CONFIG], input=config, check=True, text=True)


def main(base):
    changed = check.changed_files(".", base)
    tests = tests_of(".", changed)
    planned = steps(changed, tests)
    files, around = contents("."), surroundings(base, tests)
    prints = {step[0]: fingerprint(step, files, around) for step in planned}
    passed = json.loads(PASSED.read_text()) if PASSED.is_file() else {}
    left = left_to_run(planned, prints, passed)
    print("%d files changed since %s, %d PHPUnit files to run" % (len(changed), base, len(tests)), flush=True)
    for name in prints.keys() - {step[0] for step in left}:
        print("%-10s ok       0s  (passed before on the same files)" % name, flush=True)
    STOP.unlink(missing_ok=True)
    if any(name != "rules" for name, _, _ in left):
        start_stack(tests)
    results = run_all(left) if left else {}
    if contents(".") == files:
        passed.update({name: prints[name] for name, result in results.items() if result and not was_stopped(name)})
        PASSED.parent.mkdir(parents=True, exist_ok=True)
        PASSED.write_text(json.dumps(passed))
    failed = [name for name, result in results.items() if result is False]
    print("make gate: " + ("FAILED (%s)" % ", ".join(failed) if failed else "ok"))
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main(*sys.argv[1:]))
