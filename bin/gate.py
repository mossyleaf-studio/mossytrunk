#!/usr/bin/env python3
import subprocess
import sys
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import check

COVERAGE = "--coverage-crap4j var/coverage/crap4j.xml --coverage-xml var/coverage/coverage-xml --log-junit var/coverage/junit.xml --exclude-group timing"
PHPUNIT = "php -d pcov.enabled=1 vendor/bin/paratest --functional --processes=6 --configuration=%s --passthru-php='-d pcov.enabled=1'" % check.CONFIG
LOCKS = ("composer.lock", "package-lock.json")
ASSETS = ("assets/", "webpack.config.js", "package.json", "package-lock.json")
STOP = Path("var/check/stop")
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
        planned.append(("phpunit", ["make", "test", "PHPUNIT=" + PHPUNIT, "PHPUNIT_ARGS=" + COVERAGE], ()))
    if sources:
        planned.append(("crap", ["python3", "bin/crap_changed.py", *sources], ("phpunit",)))
        planned.append(("mutants", ["make", "mutation-changed", "COVERED=1"], ("phpunit", "phpstan")))
    planned += [(name, command, ()) for name, command in check.script_steps(changed)]
    if any(path in LOCKS for path in changed):
        planned.append(("audit", ["make", "audit"], ()))
    specs = [path[len("e2e/"):] for path in changed if path.startswith("e2e/tests/") and path.endswith(".spec.ts")]
    if any(path.startswith("assets/") or path in LAYOUT_CHECK for path in changed):
        layout = LAYOUT_SPECS if any(path in LAYOUT_CHECK for path in changed) else LAYOUT_SPECS[:1]
        specs += [spec for spec in layout if spec not in specs]
    if specs:
        planned.append(("e2e", ["make", "e2e", "PLAYWRIGHT_ARGS=" + " ".join(specs)], ()))
    elif any(path.startswith(ASSETS) for path in changed):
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


def main(base):
    changed = check.changed_files(".", base)
    tests = tests_of(".", changed)
    STOP.unlink(missing_ok=True)
    config = check.phpunit_config(Path("phpunit.dist.xml").read_text(), tests)
    subprocess.run([*check.PHP, "sh", "-c", "mkdir -p var/check && cat > " + check.CONFIG], input=config, check=True, text=True)
    print("%d files changed since %s, %d PHPUnit files to run" % (len(changed), base, len(tests)), flush=True)
    failed = [name for name, passed in run_all(steps(changed, tests)).items() if passed is False]
    print("make gate: " + ("FAILED (%s)" % ", ".join(failed) if failed else "ok"))
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main(*sys.argv[1:]))
