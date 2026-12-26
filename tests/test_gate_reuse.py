import contextlib
import io
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import check
import gate


class GateReuseTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)

    def left(self, planned, before, now):
        def prints(files):
            return {step[0]: gate.fingerprint(step, files, lambda name: []) for step in planned}

        return [name for name, _, _ in gate.left_to_run(planned, prints(now), prints(before))]

    def test_only_the_steps_that_read_what_changed_since_they_passed_run_again(self):
        planned = gate.steps(["src/Order/Domain/Order.php", "assets/vue/a.ts", "package-lock.json"], ["tests/Unit/Order/OrderTest.php"])
        php = ["deptrac", "phpstan", "phpunit", "crap", "mutants"]
        before = {"src/Order/Domain/Order.php": "1", "src/Reporting/A.php": "1", "assets/vue/a.ts": "1", "docs/a.md": "1", "e2e/tests/a.spec.ts": "1"}
        for path, again in {
            "docs/a.md": ["rules", "audit"],
            "assets/vue/a.ts": ["rules", "typecheck", "vitest", "audit", "e2e"],
            "e2e/tests/a.spec.ts": ["rules", "typecheck", "vitest", "audit", "e2e"],
            "src/Reporting/A.php": ["rules", *php, "audit", "e2e"],
            "src/Order/Domain/Order.php": ["rules", *php, "audit", "e2e", "invariants"],
            "tests/test_gate.py": ["rules", "audit"],
            "tests/Fixtures/cost-allocation.json": ["rules", *php, "typecheck", "vitest", "audit", "e2e"],
            "assets/vue/a.test.ts": ["rules", "typecheck", "vitest", "audit"],
            "tests/Unit/Order/OrderTest.php": ["rules", *php, "audit"],
            "a-new-file": ["rules", *php, "typecheck", "vitest", "audit", "e2e"],
        }.items():
            self.assertEqual(again, self.left(planned, before, {**before, path: "2"}), path)
        self.assertEqual(["audit"], self.left(planned, before, before))

    def test_a_new_test_or_base_only_concerns_the_steps_that_use_it(self):
        def around(base, tests):
            with mock.patch.object(check, "git", lambda *_: [base]), mock.patch.object(subprocess, "run", lambda *_, **__: mock.Mock(stdout="image")):
                return gate.surroundings("origin/main", tests)

        names = ("rules", "phpstan", "phpunit", "crap", "mutants", "e2e", "invariants")
        changed = lambda now: [name for name in names if around("a", ["A"])(name) != now(name)]
        self.assertEqual(["phpunit", "crap", "mutants"], changed(around("a", ["A", "B"])))
        self.assertEqual(["rules", "mutants"], changed(around("b", ["A"])))

    def test_the_mutants_never_run_on_the_coverage_of_an_earlier_gate(self):
        planned = gate.steps(["src/Order/Domain/Order.php"], ["tests/Unit/Order/OrderTest.php"])
        prints = {step[0]: "same" for step in planned}
        left = gate.left_to_run(planned, prints, {**prints, "mutants": "escaped"})
        self.assertEqual([("phpunit", ()), ("mutants", ("phpunit",))], [(name, after) for name, _, after in left])

    def test_a_gate_records_what_passed_on_a_checkout_nobody_edited(self):
        def run(results, edited=False, stopped=False):
            planned = [("rules", ["r"], ()), ("phpunit", ["p"], ())]
            ran = []
            trees = iter([{"a": "1"}, {"a": "2" if edited else "1"}])
            with mock.patch.multiple(
                gate, PASSED=self.root / "passed.json", STOP=self.root / "stop", steps=lambda *_: planned, tests_of=lambda *_: [],
                surroundings=lambda *_: lambda name: [], contents=lambda _: next(trees), start_stack=lambda _: ran.append("stack"),
                was_stopped=lambda name: stopped and name == "phpunit", run_all=lambda left: ran.extend(s[0] for s in left) or {s[0]: results[s[0]] for s in left},
            ), mock.patch.object(check, "changed_files", lambda *_: []), contextlib.redirect_stdout(io.StringIO()):
                return gate.main("base"), ran

        passing = {"rules": True, "phpunit": True}
        self.assertEqual((0, ["stack", "rules", "phpunit"]), run(passing, edited=True))
        self.assertEqual((1, ["stack", "rules", "phpunit"]), run({"rules": True, "phpunit": False}))
        self.assertEqual((0, ["stack", "phpunit"]), run(passing, stopped=True))
        self.assertEqual((0, ["stack", "phpunit"]), run(passing))
        self.assertEqual((0, []), run(passing))
