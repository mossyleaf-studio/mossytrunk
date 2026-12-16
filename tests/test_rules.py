import json
import os
import subprocess
import sys
import tempfile
import unittest
from unittest import mock
from pathlib import Path


sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import rules


class StaticLintRulesTest(unittest.TestCase):
    def fixture_tree(self):
        return tempfile.TemporaryDirectory()

    def write(self, root, path, content):
        target = root / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(content, encoding="utf-8")

    def test_translation_namespace_keys_must_match(self):
        with self.fixture_tree() as directory:
            root = Path(directory)
            self.write(root, "assets/vue/i18n/en/orders.json", '{"list": {"title": "Orders"}}')
            self.write(root, "assets/vue/i18n/fr/orders.json", '{"list": {"title": "Commandes", "empty": "Aucune"}}')

            problems = list(rules.rule_translations(root))

        self.assertTrue(any("missing in fr" not in why and "missing in en" in why for _, _, why in problems))

    def test_native_specialized_controls_are_rejected(self):
        problems = list(rules.rule_native_controls(
            "assets/vue/components/orders/OrderForm.vue",
            '<input type="date" />\n<select v-model="status" />',
            {},
        ))

        self.assertEqual(2, len(problems))

    def test_inline_phpstan_suppression_is_rejected(self):
        problems = list(rules.rule_phpstan_suppression(
            "src/Domain/Order/Order.php",
            '<?php\n// @phpstan-ignore-next-line\n$result = unknown();\n',
            {},
        ))

        self.assertEqual(1, len(problems))

    def test_json_decode_is_rejected_outside_infrastructure(self):
        problems = list(rules.rule_json_decode(
            "src/Application/Order/PlaceOrder/PlaceOrderHandler.php",
            "<?php\n$payload = json_decode($body, true);\n",
            {},
        ))

        self.assertEqual(1, len(problems))

    def test_file_responsibility_limits_are_ratchets(self):
        with self.fixture_tree() as directory:
            root = Path(directory)
            self.write(root, "src/Domain/Order/Order.php", "\n" * 863)

            problems = list(rules.rule_file_limits(root, {"fileLimits": {
                "src/Domain/Order/Order.php": 862,
            }}))

        self.assertEqual(1, len(problems))

    def build_problems(self, edits, untracked=None):
        with self.fixture_tree() as directory:
            root = Path(directory)
            git = lambda *args: subprocess.run(["git", "-c", "user.name=t", "-c", "user.email=t@t", *args], cwd=root, check=True, capture_output=True)
            git("init", "-q", "-b", "main")
            for path in ("Makefile", "common.mk", "bin/rules.py", "src/a.php"):
                self.write(root, path, "a")
            git("add", "-A")
            git("commit", "-qm", "base")
            git("checkout", "-qb", "feature")
            for path, content in edits.items():
                self.write(root, path, content)
            git("commit", "-qam", "change")
            for path, content in (untracked or {}).items():
                self.write(root, path, content)
            with mock.patch.dict(os.environ, {"RULES_BASE": "main"}):
                return [path for path, _, _ in rules.rule_build(root)]

    def test_build_files_change_in_a_pull_request_of_their_own(self):
        self.assertEqual(["Makefile"], self.build_problems({"Makefile": "b", "src/a.php": "b"}))
        self.assertEqual(["common.mk"], self.build_problems({"common.mk": "b", "src/a.php": "b"}))
        self.assertEqual(["Makefile"], self.build_problems({"Makefile": "b"}, untracked={"src/new.php": "b"}))
        self.assertEqual([], self.build_problems({"Makefile": "b", "common.mk": "b", "bin/rules.py": "b"}))
        self.assertEqual([], self.build_problems({"src/a.php": "b"}))


if __name__ == "__main__":
    unittest.main()
