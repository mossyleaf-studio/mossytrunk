#!/usr/bin/env python3
import hashlib
import json
import os
import posixpath
import re
import shlex
import signal
import subprocess
import sys
from datetime import date
from pathlib import Path

import check
import ci_plan
import rules

PASSED = Path("var/check/passed.json")
STAMP = Path("var/check/installed")
STOP = Path("var/check/stop")
FRONT = ("assets/", "templates/")
SERVED = (".js", ".ts", ".vue", ".json")
LOCKS = ("composer.lock", "package-lock.json")
MANIFESTS = ("vendor/composer/installed.json", "node_modules/.package-lock.json")
INSTALL = (
    ("composer.lock", MANIFESTS[0], ["php", "composer", "install", "--no-interaction", "--no-progress"]),
    ("package-lock.json", MANIFESTS[1], ["node", "npm", "ci", "--no-audit", "--no-fund"]),
)
TOOLING = ["bin/*", "rules.json", ".toolchain-own", "Makefile", "*.mk", ".github/*", ".githooks/*"]
JS_CHECKS = {"depcruise": ".dependency-cruiser.cjs", "crap-js": "bin/crap-js.mjs", "mutation-js": "stryker.config.mjs"}
NEVER_REUSED = ("audit",)
COMPARES_WITH_BASE = ("rules", "mutants", "crap-js", "mutation-js")
RUNS_THE_APP = ("e2e", "invariants", "journeys")
WITHOUT_COPY = ("rules", "style", "invariants", "journeys")
COVERAGE = "--coverage-crap4j var/coverage/crap4j.xml --coverage-xml var/coverage/coverage-xml --log-junit var/coverage/junit.xml"
SECOND_RUN = ["make", "e2e-run", "E2E_LANES=1", "PLAYWRIGHT_ARGS=--last-failed"]
SECOND_RUN_LIMIT = 5
CUT_SHORT = re.compile(r"^  \d+ (interrupted|did not run|errors? (was|were) not a part of any test)", re.MULTILINE)
FAILED_TESTS = re.compile(r"^  (\d+) failed\n((?:    .*\n)+)", re.MULTILINE)
RELATIVE_PATH = re.compile(r"""['"](\.\.?/[^'"\n]+)['"]""")


def contents():
    files = [path for path in check.git("ls-files", "-co", "--exclude-standard") if Path(path).is_file()]
    hashes = subprocess.run(["git", "hash-object", "--stdin-paths"], input="\n".join(files), check=True, capture_output=True, text=True)
    return dict(zip(files, hashes.stdout.split()))


def is_unit_test(path):
    return path.startswith("assets/") and ".test." in path


def package(root):
    path = Path(root, "package.json")
    return json.loads(path.read_text() or "{}") if path.is_file() else {}


def users_of(path, root):
    references = {}
    for file in root.glob("e2e/tests/**/*.[jt]s"):
        name = file.relative_to(root).as_posix()
        for target in RELATIVE_PATH.findall(file.read_text()):
            references.setdefault(posixpath.normpath(posixpath.join(posixpath.dirname(name), target)), set()).add(name)
    found, left = set(), [path]
    while left:
        new = references.get(left.pop(), set()) - found
        found |= new
        left += new
    return found


def browser_specs(changed, settings, root):
    specs = set()
    for path in changed:
        if path in settings.get("frontSpecs", []):
            specs.update(settings["frontSpecs"])
        if path.startswith("e2e/"):
            specs |= {user for user in users_of(path, root) | {path} if ci_plan.matches(user, ["e2e/tests/*.spec.[jt]s"])}
        elif path.startswith(FRONT) and not is_unit_test(path):
            specs.update(settings.get("frontSpecs", []))
    return sorted(spec for spec in specs if (root / spec).is_file())


def tests_of(root, changed, settings):
    table = settings.get("testedBy", {})
    tests, found = check.tests_by_source(root, changed)
    for source, matching in found.items():
        tests.update(matching)
        context = rules.context_of(source)
        tests.update((context and rules.context_tests(root, context, table)) or {"tests"})
    if any(path.startswith(("templates/", "translations/")) for path in changed):
        tests.add("tests/Functional")
    if any(path.startswith("tests/") and path.endswith(".php") and not path.endswith("Test.php") for path in changed):
        tests.add("tests")
    return check.once({path for path in tests if Path(root, path).exists()})


def steps(changed, checks, after, mutation, settings, base, processes="4", root=Path(".")):
    app = [path for path in changed if not ci_plan.matches(path, TOOLING)]
    present = [path for path in changed if (root / path).is_file()]
    php = any(ci_plan.matches(path, ci_plan.PHP_LINT) for path in changed)
    sources = check.php(changed, "src/")
    existing = check.php(present, "src/")
    tests = tests_of(root, changed, settings)
    specs = browser_specs(app, settings, root) if (root / "e2e").is_dir() else []
    front = [path for path in changed if path.startswith(FRONT) and not is_unit_test(path)]
    manifest = package(root)
    planned = [("rules", ["make", "rules", "RULES_BASE=" + base], ())]

    for name in ("deptrac", "phpstan"):
        if name in checks and php:
            planned.append((name, ["make", name], ()))
    script = "typecheck" in manifest.get("scripts", {})
    if (script or (root / "tsconfig.json").is_file()) and any(
        path.startswith(("assets/", "e2e/")) and path.endswith((".js", ".ts", ".vue")) or path in ("tsconfig.json", "package.json", "package-lock.json") for path in changed
    ):
        command = ["npm", "run", "typecheck"] if script else ["npx", "--no-install", "vue-tsc", "--noEmit"]
        planned.append(("typecheck", ["docker", "compose", "run", "-T", "--rm", "--no-deps", "node", *command], ()))
    awaited = bool(tests) and settings.get("testsNeedAssets", True)
    built = "build" in manifest.get("scripts", {}) and (awaited or (not specs and (front or any(ci_plan.matches(path, ci_plan.JS) for path in changed))))
    if built:
        planned.append(("assets", ["make", "assets"], ()))
    if tests:
        phpunit = "env APP_DEBUG=0 php vendor/bin/paratest --functional --processes=%s --configuration=%s" % (processes, check.CONFIG)
        reports = ""
        if sources:
            phpunit = phpunit.replace(" php ", " php -d pcov.enabled=1 ") + " --passthru-php='-d pcov.enabled=1'"
            reports = COVERAGE + " "
        command = ["make", "test", "PHPUNIT=" + phpunit, "PHPUNIT_ARGS=" + reports + "--exclude-group timing", "PHPUNIT_PROCESSES=" + processes]
        planned.append(("phpunit", command, ("assets",) if built and awaited else ()))
    if tests:
        if sources and "crap" in checks:
            planned.append(("crap", ["python3", "bin/crap_changed.py", *sources], ("phpunit",)))
        if existing and mutation:
            command = ["make", *mutation, "COVERED=1", "MUTATION_BASE=" + base, "PHPUNIT_PROCESSES=" + processes]
            planned.append(("mutants", command, ("phpunit", "phpstan") if "phpstan" in checks else ("phpunit",)))
    served = [path for path in present if path.startswith("assets/") and path.endswith(SERVED)]
    if served and ("test-js" in checks or "vitest" in {**manifest.get("dependencies", {}), **manifest.get("devDependencies", {})}):
        planned.append(("vitest", check.NODE + ["vitest", "related", "--run", "--passWithNoTests", *served], ()))
    for name, own in JS_CHECKS.items():
        if name in checks and any(ci_plan.matches(path, ci_plan.JS + [own]) for path in changed):
            planned.append((name, ["make", name, "JS_BASE=" + base], ()))
    if "audit" in checks and any(path in LOCKS for path in changed):
        planned.append(("audit", ["make", "audit"], ()))
    if specs:
        planned.append(("e2e", ["make", "e2e", "PLAYWRIGHT_ARGS=" + " ".join(spec.removeprefix("e2e/") for spec in specs)], ()))

    own_stack = ["env", "-u", "APP_SOURCE", "-u", "POSTGRES_FSYNC"]
    invariants = settings.get("invariants")
    if invariants and any(ci_plan.matches(path, invariants["folders"]) for path in app):
        planned.append(("invariants", [*own_stack, "sh", "-c", invariants["command"]], ()))
    journeys = settings.get("journeys")
    scripts = [path for path in present if journeys and ci_plan.matches(path, [journeys["scripts"]])]
    if scripts:
        planned.append(("journeys", [*own_stack, "GATE_STOP=%s" % STOP, *shlex.split(journeys["command"]), *scripts], ()))
    if php:
        names = tuple(name for name, _, _ in planned)
        planned += [(name, ["make", name], names) for name in after]
    return planned


def fingerprints(planned, files, extra, around, settings, after=()):
    reads = {name: globs + extra.get(name, []) for name, globs in ci_plan.READS.items()}
    known = [glob for globs in reads.values() for glob in globs] + ci_plan.READ_BY_NO_TOOL
    journeys = settings.get("journeys", {})
    driven = ci_plan.APP + ci_plan.JS + ["templates/*", "translations/*", "public/*", ".env"]
    reads.update({
        "rules": ["*"],
        "phpunit": reads["crap"],
        "mutants": reads["crap"] + reads["phpstan"],
        "typecheck": ci_plan.JS_LINT + ["e2e/*"],
        "vitest": reads["test-js"],
        "assets": ci_plan.JS + ["templates/*"],
        "invariants": ci_plan.APP + [".env", ".env.test"] + settings.get("invariants", {}).get("folders", []),
        "journeys": driven + [journeys.get("scripts", "")] + journeys.get("folders", []),
    })
    reads.update({name: reads.get(name, []) + reads["crap"] for name in after})
    unknown = {path for path in files if not ci_plan.matches(path, known)}

    def read_by(name):
        return sorted(
            (path, digest) for path, digest in files.items()
            if (path in unknown or name not in reads or ci_plan.matches(path, reads[name]))
            and not (name in ("e2e", "assets") and is_unit_test(path))
            and not (name in RUNS_THE_APP and ci_plan.matches(path, TOOLING))
        )

    return {name: hashlib.sha256(json.dumps([command, read_by(name), around(name)]).encode()).hexdigest() for name, command, _ in planned}


def image_id(name):
    return subprocess.run(["docker", "image", "inspect", "-f", "{{.Id}}", name], capture_output=True, text=True).stdout.strip()


def surroundings(base, image, tests):
    start = check.git("merge-base", base, "HEAD")[0]
    return lambda name: [image, date.today().isoformat()] + [start] * (name in COMPARES_WITH_BASE) + tests * (name == "phpunit")


def left_to_run(planned, prints, passed):
    left = {name for name, _, _ in planned if name in NEVER_REUSED or passed.get(name) != prints[name]}
    if left & {"crap", "mutants"}:
        left.add("phpunit")
    if "phpunit" in left:
        left.add("assets")
    return [(name, command, tuple(needed for needed in after if needed in left)) for name, command, after in planned if name in left]


def browser_report(planned, left, changed):
    command = next((command for name, command, _ in left if name == "e2e"), None)
    if command:
        return "e2e runs %s (CI runs the rest)" % command[2].removeprefix("PLAYWRIGHT_ARGS=")
    if all(name != "e2e" for name, _, _ in planned) and ci_plan.plan([], changed, {})["e2e"]:
        return "no browser test here, the pull request's CI runs them"
    return None


def failed_tests(output):
    summaries = FAILED_TESTS.findall(output)
    if not summaries or CUT_SHORT.search(output):
        return []
    count, lines = summaries[-1]
    return [line.strip().rstrip("\u2500 ") for line in lines.splitlines()] if int(count) <= SECOND_RUN_LIMIT else []


def server_death():
    service = (ci_plan.make_variable("E2E_SERVICES") or ["php-e2e"])[0]
    compose = ["docker", "compose", "--profile", "e2e"]
    listed = check.execute([*compose, "ps", "-a", "--format", "json", service]).stdout.splitlines()
    state = next((json.loads(line) for line in listed if line.startswith("{")), {})
    if not state:
        return None
    if state.get("State") == "running" and state.get("Health") != "unhealthy":
        if check.execute([*compose, "exec", "-T", service, "curl", "-s", "-o", "/dev/null", "-m", "10", "http://localhost:2019/metrics"]).returncode == 0:
            return None
    logs = check.execute([*compose, "logs", "--tail", "40", service]).stdout
    return "the browser test server died (exit code %s), no second run\n%s" % (state.get("ExitCode", "unknown"), logs)


def browser(command):
    result = check.execute(command)
    if result.returncode == 0:
        return result
    death = server_death()
    if death:
        result.stdout += "\n" + death
        return result
    again = failed_tests(result.stdout)
    if not again:
        return result
    second = check.execute(SECOND_RUN)
    second.log = result.stdout + "\n" + second.stdout
    second.notes = ["needed a second run: " + test for test in again]
    return second


def run_step(step):
    passed = check.run(step, browser if step[0] == "e2e" else check.execute)
    if passed is False:
        STOP.parent.mkdir(parents=True, exist_ok=True)
        STOP.touch()
    return passed


def stamp():
    files = [Path(path) for path in LOCKS + MANIFESTS]
    return hashlib.sha256(b"\0".join(file.read_bytes() if file.is_file() else b"missing" for file in files)).hexdigest()


def install():
    wanted = [(manifest, command) for lock, manifest, command in INSTALL if Path(lock).is_file()]
    if all(Path(manifest).is_file() for manifest, _ in wanted) and STAMP.is_file() and STAMP.read_text() == stamp():
        return True
    for _, (service, *command) in wanted:
        if not check.run(("install-" + service, ["env", "APP_SOURCE=./", "docker", "compose", "run", "-T", "--rm", "--no-deps", service, *command])):
            return False
    STAMP.parent.mkdir(parents=True, exist_ok=True)
    STAMP.write_text(stamp())
    return True


def start_stack(tests):
    for phase in ("copy", "start"):
        if not check.run((phase, ["bin/qa-source", phase])):
            return phase
    config = check.phpunit_config(Path("phpunit.dist.xml").read_text(), tests)
    subprocess.run([*check.PHP, "sh", "-c", "mkdir -p var/check && cat > " + check.CONFIG], input=config, check=True, text=True)
    return None


def stop_stack():
    subprocess.run(["bin/qa-source", "down"], check=False)


def failed(*names):
    print("make gate: FAILED (%s)" % ", ".join(names))
    return 1


def interrupted(number, _):
    for again in (signal.SIGINT, signal.SIGTERM):
        signal.signal(again, signal.SIG_IGN)
    # Stopped from here: a `finally` would first wait for the steps still running.
    stop_stack()
    failed("interrupted")
    sys.stdout.flush()
    os._exit(128 + number)


def main(base="origin/main"):
    if not os.environ.get("COMPOSE_PROJECT_NAME", "").endswith("-gate"):
        return failed("COMPOSE_PROJECT_NAME does not end in -gate: run `make gate`, the dev stack is left alone")
    config = json.loads(Path("rules.json").read_text())
    extra, settings = config.get("ci", {}), config.get("gate", {})
    if not settings.get("image"):
        return failed('rules.json names no development image: set "gate": {"image": "<name>"}')
    os.environ.update(APP_SOURCE="app_source", POSTGRES_FSYNC="off")
    STOP.unlink(missing_ok=True)
    checks, after, mutation, processes = (ci_plan.make_variable(name) for name in ("CHECKS", "CHECKS_AFTER", "MUTATION", "PHPUNIT_PROCESSES"))
    processes = (processes or ["4"])[0]

    def plan():
        return steps(changed, checks, after, mutation, settings, base, processes)

    changed = check.changed_files(base)
    present = [path for path in changed if Path(path).is_file()]
    styled = bool(check.style_steps(present, check.ONE_OFF_PHP))
    results = {}
    if styled or len(plan()) > 1:
        if not install():
            return failed("install")
    if styled:
        results["style"] = check.run(("style", ["env", "APP_SOURCE=./", sys.executable, "bin/check.py", "--style", "--base", base]))
    check.follow_file_limits(".", base)
    changed = check.changed_files(base)
    planned = plan()
    files = contents()
    passed = json.loads(PASSED.read_text()) if PASSED.is_file() else {}
    image = image_id(settings["image"])
    tests = tests_of(".", changed, settings)
    prints = fingerprints(planned, files, extra, surroundings(base, image, tests), settings, after)
    left = left_to_run(planned, prints, passed if image else {})
    names = [name for name, _, _ in left]
    print("%d files changed since %s" % (len(changed), base), flush=True)
    for name in [name for name in prints if name not in names]:
        print("%-11s ok       0s  (passed before on the same files)" % name, flush=True)
    report = browser_report(planned, left, changed)
    if report:
        print(report, flush=True)
    copied = any(name not in WITHOUT_COPY for name in names)
    try:
        if copied:
            phase = start_stack(tests)
            if phase:
                return failed(phase)
        if left:
            results.update(check.run_all(left, run_step))
    finally:
        if copied:
            stop_stack()
    image = image_id(settings["image"])
    if not image:
        print("no Docker image %s (gate.image of rules.json): nothing is recorded, the next gate runs every step again" % settings["image"])
    elif contents() == files:
        prints = fingerprints(planned, files, extra, surroundings(base, image, tests), settings, after)
        passed.update({name: prints[name] for name, result in results.items() if result and name in prints})
        PASSED.parent.mkdir(parents=True, exist_ok=True)
        PASSED.write_text(json.dumps(passed))
    broken = [name for name, result in results.items() if result is False]
    if broken:
        return failed(*broken)
    print("make gate: ok")
    return 0


if __name__ == "__main__":
    signal.signal(signal.SIGINT, interrupted)
    signal.signal(signal.SIGTERM, interrupted)
    sys.exit(main(*sys.argv[1:]))
