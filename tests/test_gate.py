import os
import shutil
import signal
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import check
import crap_changed
import gate
from tests.test_gate_reuse import GateReuseTest

STEPS = ".claude/skills/verify-mossytrunk/steps/"


class GateTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)
        for path in ("tests/Unit/Stock/Domain/StockItemTest.php", "tests/Functional/Stock/ReceiveTest.php", "tests/Unit/Order/OrderTest.php"):
            self.write(path)

    def write(self, path, content=""):
        (self.root / path).parent.mkdir(parents=True, exist_ok=True)
        (self.root / path).write_text(content)

    def commands(self, *changed):
        return {name: command for name, command, _ in gate.steps(list(changed), gate.tests_of(self.root, list(changed)))}

    def test_only_the_house_rules_read_a_change_no_other_tool_reads(self):
        self.assertEqual(["rules"], list(self.commands("docs/a.md", "translations/pages.fr.yaml")))

    def test_the_tests_are_those_of_the_changed_folders_and_those_that_import_a_changed_class(self):
        self.write("tests/Functional/Reporting/LedgerTest.php", "<?php\nuse App\\Stock\\Domain\\StockItem;\n")
        self.assertEqual(
            ["tests/Functional/Reporting/LedgerTest.php", "tests/Functional/Stock/ReceiveTest.php", "tests/Unit/Stock/Domain/StockItemTest.php"],
            gate.tests_of(self.root, ["src/Stock/Domain/StockItem.php"]),
        )

    def test_changed_code_no_test_is_known_for_runs_them_all(self):
        self.assertEqual(["tests"], gate.tests_of(self.root, ["src/Kernel.php"]))
        self.assertEqual([], gate.tests_of(self.root, ["docs/a.md"]))

    def test_changed_code_is_analysed_tested_and_mutated(self):
        self.assertEqual(["rules", "deptrac", "phpstan", "phpunit", "crap", "mutants"], list(self.commands("src/Design/Domain/Design.php")))
        self.assertEqual(["rules", "phpstan", "phpunit"], list(self.commands("tests/Unit/Order/OrderTest.php")))

    def test_phpunit_runs_without_debug_and_records_coverage_only_when_a_step_reads_it(self):
        for changed, covered in (("src/Kernel.php", True), ("tests/Unit/Order/OrderTest.php", False)):
            command = " ".join(self.commands(changed)["phpunit"])
            self.assertIn("PHPUNIT=env APP_DEBUG=0 php ", command)
            self.assertEqual((covered, covered), ("pcov.enabled=1" in command, "--coverage-" in command), changed)

    def test_the_mutants_wait_for_the_coverage_and_the_types(self):
        after = {name: needed for name, _, needed in gate.steps(["src/Order/Domain/Order.php"], ["tests/Unit/Order/OrderTest.php"])}
        self.assertEqual(("phpunit", "phpstan"), after["mutants"])
        self.assertEqual(("phpunit",), after["crap"])

    def test_a_step_is_not_run_when_one_it_needs_failed(self):
        ran = []
        results = gate.run_all([("a", ["a"], ()), ("b", ["b"], ("a",)), ("c", ["c"], ())], lambda step: ran.append(step[0]) or step[0] != "a")
        self.assertEqual({"a": False, "b": None, "c": True}, results)
        self.assertEqual(["a", "c"], sorted(ran))

    def test_a_failed_step_asks_the_journeys_to_stop(self):
        stop = self.root / "stop"
        with mock.patch.object(gate, "STOP", stop), mock.patch.object(check, "run", lambda step: step[0] == "rules"):
            self.assertTrue(gate.run_step(("rules", ["make"])))
            self.assertFalse(stop.exists())
            self.assertFalse(gate.run_step(("phpunit", ["make"])))
            self.assertTrue(stop.exists())

    @unittest.skipUnless(shutil.which("lockf"), "the journeys only run on a Mac")
    def test_the_journeys_left_are_not_replayed_once_a_step_failed(self):
        self.write("verify", '#!/bin/sh\necho "$@" >> "$CALLS"\n[ "$2" != a.mjs ] || touch "$STOP_AFTER_A"\n')
        (self.root / "verify").chmod(0o755)
        stop, calls = self.root / "stop", self.root / "calls"

        def replay(stop_after_a):
            calls.write_text("")
            command = ["make", "journeys", "VERIFY=%s/verify" % self.root, "JOURNEYS=a.mjs b.mjs", "STOP=%s" % stop]
            env = {**os.environ, "TMPDIR": str(self.root), "CALLS": str(calls), "STOP_AFTER_A": str(stop_after_a)}
            result = subprocess.run(command, cwd=Path(__file__).parents[1], env=env, capture_output=True, text=True)
            return result.returncode, calls.read_text().splitlines(), "\nstopped: " in result.stdout

        self.assertEqual((0, ["up", "reset", "run a.mjs", "reset", "run b.mjs", "down"], False), replay(self.root / "other"))
        self.assertEqual((0, ["up", "reset", "run a.mjs", "down"], True), replay(stop))
        self.assertEqual((0, [], True), replay(stop))

    def test_changed_front_code_is_typed_tested_and_built(self):
        commands = self.commands("assets/vue/a.ts", "assets/styles/a.css")
        self.assertEqual(["rules", "typecheck", "vitest", "e2e"], list(commands))
        self.assertEqual("PLAYWRIGHT_ARGS=tests/layout.spec.ts", commands["e2e"][-1])
        self.assertEqual(["related", "--run", "assets/vue/a.ts"], commands["vitest"][-3:])
        self.assertEqual(["npm", "run", "typecheck"], commands["typecheck"][-3:])
        self.assertEqual(["rules", "typecheck", "vitest"], list(self.commands("assets/vue/a.test.ts")))
        self.assertIn("audit", self.commands("package-lock.json"))
        self.assertIn("assets", self.commands("webpack.config.js"))
        self.assertNotIn("e2e", self.commands("webpack.config.js"))

    def test_the_layout_spec_runs_once_beside_the_changed_specs_when_the_front_or_the_check_changed(self):
        def specs(*changed):
            return self.commands(*changed)["e2e"][-1]

        self.assertEqual("PLAYWRIGHT_ARGS=tests/orders.spec.ts tests/layout.spec.ts", specs("assets/vue/a.ts", "e2e/tests/orders.spec.ts"))
        self.assertEqual("PLAYWRIGHT_ARGS=tests/layout.spec.ts tests/layout-measure.spec.ts", specs("assets/vue/a.ts", "e2e/tests/layout.spec.ts"))
        self.assertEqual("PLAYWRIGHT_ARGS=tests/layout.spec.ts tests/layout-measure.spec.ts", specs("e2e/tests/support/measure.ts"))
        self.assertNotIn("e2e", self.commands("e2e/tests/support/api.ts"))

    def test_only_the_changed_specs_and_journeys_run(self):
        commands = self.commands("e2e/tests/orders.spec.ts", "e2e/tests/stock.spec.ts", "e2e/tests/support/api.ts", STEPS + "orders.mjs", STEPS + "planning.mjs")
        self.assertEqual("PLAYWRIGHT_ARGS=tests/orders.spec.ts tests/stock.spec.ts", commands["e2e"][-1])
        self.assertEqual(["JOURNEYS=%sorders.mjs %splanning.mjs" % (STEPS, STEPS), "STOP=var/check/stop"], commands["journeys"][-2:])
        self.assertEqual(["rules", "typecheck"], list(self.commands("e2e/tests/support/api.ts", ".claude/skills/verify-mossytrunk/drive.mjs")))
        self.assertEqual(["rules"], list(self.commands(".claude/skills/verify-mossytrunk/drive.mjs")))

    def test_the_stock_and_order_promises_run_when_their_code_changed(self):
        for path in ("src/Stock/Domain/StockItem.php", "migrations/Version1.php", "src/Shared/Infrastructure/Persistence/Doctrine/WorkspaceLock.php"):
            self.assertIn("invariants", self.commands(path))
        self.assertNotIn("invariants", self.commands("src/Design/Domain/Design.php", "tests/Unit/Stock/Domain/StockItemTest.php"))

    def test_the_invariants_run_when_a_variant_or_format_edit_changed(self):
        for path in (
            "src/Product/Application/Variants/SoldVariants.php",
            "src/Product/Application/UpdateCategory/UpdateCategoryHandler.php",
            "src/Product/Application/UpdateProduct/UpdateProductHandler.php",
            "src/Product/Application/BatchUpdateProducts/ProductBatchPatch.php",
            "src/Product/Domain/FormatPrices.php",
            "src/Product/Application/OfferedVariants.php",
            "src/Product/Application/CategoryFormats.php",
            "src/Product/Infrastructure/Persistence/Doctrine/DoctrineVariantRelabelling.php",
            "src/Shared/Domain/VariantLabel.php",
            "src/Design/Application/AddDesignVariant/AddDesignVariantHandler.php",
            "src/Design/Application/RenameDesignVariant/RenameDesignVariantHandler.php",
            "src/Design/Application/RemoveDesignVariant/RemoveDesignVariantHandler.php",
        ):
            self.assertIn("invariants", self.commands(path), path)
        self.assertNotIn("invariants", self.commands("src/Product/Application/ListProducts/ListProductsHandler.php", "src/Design/Domain/Design.php"))

    def test_the_crap_limits_are_read_for_the_changed_classes_only(self):
        report = "\n".join((
            "   12.00  complexity  4  coverage  20.00%  App\\Order\\Domain\\Order::total",
            "   41.00  App\\Order\\Domain\\Order: its methods add up above CRAP 40, split the class",
            "   30.00  complexity  5  coverage   0.00%  App\\Order\\Domain\\OrderLine::total",
        ))
        self.assertEqual(report.splitlines()[:2], crap_changed.problems(report, ["src/Order/Domain/Order.php"]))


VERIFY = Path(__file__).parents[1] / ".claude/skills/verify-mossytrunk/verify"
DOCKER = """#!/usr/bin/env python3
import json, os, sys
with open(os.environ["CALLS"], "a") as calls:
    calls.write(" ".join(sys.argv[1:]) + "\\n")
if sys.argv[1] == "ps":
    of_code = any(argument.startswith("label=com.docker.compose.service=") for argument in sys.argv)
    print(os.environ.get("CODE_OWNER" if of_code else "OWNER", ""))
if sys.argv[1:3] == ["compose", "config"]:
    ports = [os.environ[name] for name in ("HTTP_PORT", "DEV_SERVER_PORT", "OIDC_PORT", "POSTGRES_PORT")]
    ports += [os.environ["VERIFY_PORT_%d" % n] for n in range(1, 5) if "VERIFY_PORT_%d" % n in os.environ]
    print(json.dumps({"name": os.environ["COMPOSE_PROJECT_NAME"], "services": {"a": {"ports": [{"published": port} for port in ports]}}}))
"""


class VerifyTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)
        (self.root / "docker").write_text(DOCKER)
        (self.root / "docker").chmod(0o755)

    def verify(self, *args, **settings):
        calls = self.root / "calls"
        calls.write_text("")
        env = {name: value for name, value in os.environ.items() if not name.startswith("VERIFY_")}
        env.update({"PATH": "%s:%s" % (self.root, env["PATH"]), "CALLS": str(calls)}, **settings)
        result = subprocess.run([VERIFY, *args], env=env, capture_output=True, text=True)
        return result.returncode, result.stderr, calls.read_text()

    def test_without_a_ticket_the_settings_the_gate_exports_are_ignored(self):
        code, error, calls = self.verify("sql", "select 1", COMPOSE_PROJECT_NAME="ticket-9-qa", HTTP_PORT="0", POSTGRES_PORT="0")
        self.assertEqual((0, ""), (code, error))
        self.assertIn("compose exec -T database psql -U app -d app -At -c select 1", calls)

    def test_each_reviewer_of_a_ticket_reads_its_own_database_of_the_ticket_stack(self):
        code, error, calls = self.verify("sql", "select 1", VERIFY_TICKET="1099", VERIFY_REVIEWER="4")
        self.assertEqual((0, ""), (code, error))
        self.assertIn("label=com.docker.compose.project=mossytrunk-ticket-1099", calls)
        self.assertIn("-d app_verify4 ", calls)

    def test_wrong_settings_are_refused_before_docker_is_called(self):
        for settings in ({"VERIFY_TICKET": "0"}, {"VERIFY_TICKET": "1100"}, {"VERIFY_TICKET": "abc"}, {"VERIFY_TICKET": "7", "VERIFY_REVIEWER": "5"}, {"VERIFY_REVIEWER": "2"}):
            for command in ("up", "doctor", "reset", "sql", "down"):
                with self.subTest(command=command, **settings):
                    code, error, calls = self.verify(command, **settings)
                    self.assertEqual((1, ""), (code, calls))
                    self.assertIn("from 1 to 1099", error)

    def test_the_ports_of_louis_stack_are_refused(self):
        for port in ("8080", "8081", "8092", "5433"):
            code, error, calls = self.verify("sql", "select 1", VERIFY_HTTP_PORT=port)
            self.assertEqual(1, code)
            self.assertIn("ports outside the verify block", error)
            self.assertNotIn("psql", calls)

    def test_a_ticket_stack_of_another_worktree_is_refused_with_both_folders(self):
        code, error, calls = self.verify("sql", "select 1", VERIFY_TICKET="7", OWNER=str(self.root))
        self.assertEqual(1, code)
        self.assertIn("runs from %s, not from your worktree %s" % (self.root, VERIFY.parents[3]), error)
        self.assertNotIn("psql", calls)

    def test_without_a_ticket_a_shared_stack_serving_another_worktree_is_refused_with_both_folders(self):
        for command in ("run", "reset", "sql", "doctor", "down"):
            with self.subTest(command=command):
                code, error, calls = self.verify(command, CODE_OWNER=str(self.root))
                self.assertEqual(1, code)
                self.assertIn("runs from %s, not from your worktree %s" % (self.root, VERIFY.parents[3]), error)
                self.assertNotIn(" exec ", calls)
                self.assertNotIn(" down ", calls)

    def test_a_database_container_kept_from_another_worktree_does_not_block_the_one_serving_yours(self):
        code, error, _ = self.verify("sql", "select 1", OWNER=str(self.root), CODE_OWNER=str(VERIFY.parents[3]))
        self.assertEqual((0, ""), (code, error))


CHECK_SH = Path(__file__).parents[1] / ".claude/skills/verify-mossytrunk-invariants/check.sh"

FAKE_DOCKER = """#!/bin/sh
echo "$COMPOSE_PROJECT_NAME $*" >> "$CALLS"
case "$*" in *" run "*)
  trap 'exit 0' INT TERM HUP
  while [ -e "$HOLD" ]; do sleep 0.05; done ;;
esac
"""


class InvariantsStackTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)
        (self.root / "docker").write_text(FAKE_DOCKER)
        (self.root / "docker").chmod(0o755)
        self.hold = self.root / "hold"
        self.hold.touch()

    def start(self, calls):
        env = dict(os.environ, PATH="%s:%s" % (self.root, os.environ["PATH"]), CALLS=str(self.root / calls), HOLD=str(self.hold))
        process = subprocess.Popen(
            ["sh", str(CHECK_SH)],
            env=env,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            start_new_session=True,
            preexec_fn=lambda: signal.signal(signal.SIGINT, signal.SIG_DFL),
        )
        self.addCleanup(process.wait)
        self.addCleanup(self.hold.unlink, missing_ok=True)
        deadline = time.monotonic() + 10
        while " run " not in self.read(calls):
            self.assertLess(time.monotonic(), deadline)
            time.sleep(0.02)
        return process

    def read(self, calls):
        path = self.root / calls
        return path.read_text() if path.exists() else ""

    def projects(self, calls):
        return {line.split()[0] for line in self.read(calls).splitlines() if " compose " in line}

    def test_two_runs_at_once_each_have_their_own_stack_and_remove_all_of_it(self):
        runs = {calls: self.start(calls) for calls in ("first", "second")}
        self.hold.unlink()
        for calls, process in runs.items():
            self.assertEqual(0, process.wait(10))
            self.assertIn("down --volumes --remove-orphans", self.read(calls).splitlines()[-1])
        self.assertEqual(1, len(self.projects("first")))
        self.assertTrue(self.projects("first").isdisjoint(self.projects("second")))

    def test_an_interrupted_run_removes_its_stack_and_starts_nothing_else(self):
        for sent in (signal.SIGINT, signal.SIGTERM, signal.SIGHUP):
            with self.subTest(sent.name):
                self.hold.touch()
                process = self.start(sent.name)
                os.killpg(process.pid, sent)
                self.assertNotEqual(0, process.wait(10))
                calls = self.read(sent.name)
                self.assertEqual(1, calls.count(" run "))
                self.assertIn(" down ", calls.splitlines()[-1])


if __name__ == "__main__":
    unittest.main()
