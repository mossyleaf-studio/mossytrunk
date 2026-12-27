import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).parents[1]
sys.path.insert(0, str(ROOT / "bin"))
import check
from tests.test_upgrade_postgres import UpgradePostgresTest


class CheckTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)

    def write(self, path, content=""):
        (self.root / path).parent.mkdir(parents=True, exist_ok=True)
        (self.root / path).write_text(content)

    def test_the_related_tests_are_the_changed_ones_and_those_of_the_changed_classes(self):
        self.write("tests/Unit/Stock/StockItemTest.php")
        self.write("tests/Functional/Stock/ReceiveTest.php", "<?php\nuse App\\Stock\\Domain\\StockItem;\n")
        self.write("tests/Unit/Stock/StockItemsTest.php", "<?php\nuse App\\Stock\\Domain\\StockItems;\n")
        self.write("tests/Unit/Order/OrderTest.php")
        changed = ["src/Stock/Domain/StockItem.php", "tests/Unit/Order/OrderTest.php", "tests/Support/Json.php", "docs/a.md"]
        self.assertEqual(
            ["tests/Functional/Stock/ReceiveTest.php", "tests/Unit/Order/OrderTest.php", "tests/Unit/Stock/StockItemTest.php"],
            check.related_tests(self.root, changed),
        )

    def test_a_file_limit_follows_the_file_and_keeps_one_raised_on_purpose(self):
        rules = '{\n    "fileLimits": {\n        "src/A.php": %d,\n        "src/B.php": 9\n    },\n    "other": {"src/A.php": 5}\n}\n'
        git = lambda *args: subprocess.run(["git", "-c", "user.name=t", "-c", "user.email=t@t", *args], cwd=self.root, check=True, capture_output=True)
        self.write("rules.json", rules % 5)
        self.write("src/A.php", "line\n" * 5)
        git("init", "-q", "-b", "main")
        git("add", "-A")
        git("commit", "-qm", "main")
        for lines, limit in ((3, 3), (4, 4), (7, 5)):
            self.write("src/A.php", "line\n" * lines)
            check.follow_file_limits(self.root, "main")
            self.assertEqual(rules % limit, (self.root / "rules.json").read_text())
        self.write("rules.json", rules % 7)
        check.follow_file_limits(self.root, "main")
        self.assertEqual(rules % 7, (self.root / "rules.json").read_text())

    def test_eslint_fixes_the_changed_files_of_the_front_and_of_the_browser_tests(self):
        changed = ["assets/vue/a.ts", "e2e/playwright.config.ts", "e2e/tests/orders.spec.ts", "e2e/package.json", "eslint.config.js"]
        steps = []
        with mock.patch.object(check, "changed_files", return_value=changed), mock.patch.object(check, "follow_file_limits"), mock.patch.object(check, "run", lambda step: steps.append(step) or True), mock.patch.object(sys, "argv", ["check.py", "--style"]):
            self.assertEqual(0, check.main())
        self.assertEqual([("eslint", [*check.NODE, "eslint", "--fix", "--max-warnings", "0", *changed[:3]])], steps)

    def test_the_configuration_keeps_the_strict_options_and_runs_only_the_given_tests(self):
        source = (ROOT / "phpunit.dist.xml").read_text()
        config = check.phpunit_config(source, ["tests/Unit/Order/OrderTest.php", "tests/Functional/Stock"])
        self.assertIn('failOnWarning="true"', config)
        self.assertIn('bootstrap="../../tests/bootstrap.php"', config)
        self.assertIn("<directory>../../src</directory>", config)
        self.assertIn("<file>../../tests/Unit/Order/OrderTest.php</file><directory>../../tests/Functional/Stock</directory>", config)
        self.assertNotIn("<directory>tests/Unit</directory>", config)


if __name__ == "__main__":
    unittest.main()
