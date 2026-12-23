import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import crap_changed
import gate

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

    def test_the_mutants_wait_for_the_coverage_and_the_types(self):
        after = {name: needed for name, _, needed in gate.steps(["src/Order/Domain/Order.php"], ["tests/Unit/Order/OrderTest.php"])}
        self.assertEqual(("phpunit", "phpstan"), after["mutants"])
        self.assertEqual(("phpunit",), after["crap"])

    def test_a_step_is_not_run_when_one_it_needs_failed(self):
        ran = []
        results = gate.run_all([("a", ["a"], ()), ("b", ["b"], ("a",)), ("c", ["c"], ())], lambda step: ran.append(step[0]) or step[0] != "a")
        self.assertEqual({"a": False, "b": None, "c": True}, results)
        self.assertEqual(["a", "c"], sorted(ran))

    def test_changed_front_code_is_typed_tested_and_built(self):
        commands = self.commands("assets/vue/a.ts", "assets/styles/a.css")
        self.assertEqual(["rules", "typecheck", "vitest", "assets"], list(commands))
        self.assertEqual(["related", "--run", "assets/vue/a.ts"], commands["vitest"][-3:])
        self.assertIn("audit", self.commands("package-lock.json"))
        self.assertNotIn("assets", self.commands("assets/vue/a.ts", "e2e/tests/orders.spec.js"))

    def test_only_the_changed_specs_and_journeys_run(self):
        commands = self.commands("e2e/tests/orders.spec.js", "e2e/tests/stock.spec.js", "e2e/tests/support/api.js", STEPS + "orders.mjs", STEPS + "tour.mjs")
        self.assertEqual("PLAYWRIGHT_ARGS=tests/orders.spec.js tests/stock.spec.js", commands["e2e"][-1])
        self.assertEqual("JOURNEYS=%sorders.mjs %stour.mjs" % (STEPS, STEPS), commands["journeys"][-1])
        self.assertEqual(["rules"], list(self.commands("e2e/tests/support/api.js", ".claude/skills/verify-mossytrunk/drive.mjs")))

    def test_the_stock_and_order_promises_run_when_their_code_changed(self):
        for path in ("src/Stock/Domain/StockItem.php", "migrations/Version1.php", "src/Shared/Infrastructure/Persistence/Doctrine/WorkspaceLock.php"):
            self.assertIn("invariants", self.commands(path))
        self.assertNotIn("invariants", self.commands("src/Design/Domain/Design.php", "tests/Unit/Stock/Domain/StockItemTest.php"))

    def test_the_crap_limits_are_read_for_the_changed_classes_only(self):
        report = "\n".join((
            "   12.00  complexity  4  coverage  20.00%  App\\Order\\Domain\\Order::total",
            "   41.00  App\\Order\\Domain\\Order: its methods add up above CRAP 40, split the class",
            "   30.00  complexity  5  coverage   0.00%  App\\Order\\Domain\\OrderLine::total",
        ))
        self.assertEqual(report.splitlines()[:2], crap_changed.problems(report, ["src/Order/Domain/Order.php"]))


if __name__ == "__main__":
    unittest.main()
