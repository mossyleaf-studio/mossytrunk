import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import gate

CHECKS = ["cs", "phpstan", "crap", "test-js"]


class GateTest(unittest.TestCase):
    def goals(self, *changed):
        return {name: command[1:] for name, command in gate.steps(list(changed), CHECKS)}

    def test_every_check_runs_whatever_changed(self):
        self.assertEqual(["rules", *CHECKS], list(self.goals("docs/a.md")))

    def test_the_changed_lines_are_mutated_on_the_coverage_of_the_same_run(self):
        self.assertEqual(["crap", "mutation-changed"], self.goals("docs/a.md")["crap"])

    def test_only_the_changed_specs_run(self):
        goals = self.goals("e2e/tests/orders.spec.js", "e2e/tests/support/api.js", "e2e/tests/stock.spec.js")
        self.assertEqual(["e2e", "PLAYWRIGHT_ARGS=tests/orders.spec.js tests/stock.spec.js"], goals["e2e"])
        self.assertNotIn("e2e", self.goals("e2e/tests/support/api.js"))

    def test_only_the_changed_journeys_are_replayed(self):
        steps = ".claude/skills/verify-mossytrunk/steps/"
        goals = self.goals(steps + "designs.mjs", steps + "orders.mjs", ".claude/skills/verify-mossytrunk/drive.mjs", "src/Design/Domain/Design.php")
        self.assertEqual(["journeys", "JOURNEYS=%sdesigns.mjs %sorders.mjs" % (steps, steps)], goals["journeys"])
        self.assertNotIn("journeys", self.goals("src/Design/Domain/Design.php"))

    def test_the_stock_and_order_promises_run_when_their_code_changed(self):
        for path in ("src/Stock/Domain/StockItem.php", "migrations/Version1.php", "src/Shared/Infrastructure/Persistence/Doctrine/WorkspaceLock.php"):
            self.assertIn("invariants", self.goals(path))
        self.assertNotIn("invariants", self.goals("src/Design/Domain/Design.php", "tests/Unit/Stock/Domain/StockItemTest.php"))


if __name__ == "__main__":
    unittest.main()
