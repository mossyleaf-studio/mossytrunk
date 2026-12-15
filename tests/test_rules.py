import json
import sys
import tempfile
import unittest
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

            problems = list(rules.rule_translation_keys(root))

        self.assertTrue(any("missing in fr" not in why and "missing in en" in why for _, _, why in problems))

    def test_native_specialized_controls_are_rejected(self):
        problems = list(rules.rule_native_controls(
            "assets/vue/components/orders/OrderForm.vue",
            '<input type="date" />\n<select v-model="status" />',
        ))

        self.assertEqual(2, len(problems))

    def test_inline_phpstan_suppression_is_rejected(self):
        problems = list(rules.rule_phpstan_suppressions(
            "src/Domain/Order/Order.php",
            '<?php\n// @phpstan-ignore-next-line\n$result = unknown();\n',
        ))

        self.assertEqual(1, len(problems))

    def test_json_decode_is_rejected_outside_infrastructure(self):
        problems = list(rules.rule_json_decode(
            "src/Application/Order/PlaceOrder/PlaceOrderHandler.php",
            "<?php\n$payload = json_decode($body, true);\n",
        ))

        self.assertEqual(1, len(problems))

    def test_file_responsibility_limits_are_ratchets(self):
        with self.fixture_tree() as directory:
            root = Path(directory)
            self.write(root, "src/Domain/Order/Order.php", "\n" * 863)

            problems = list(rules.rule_file_limits(root, {
                "src/Domain/Order/Order.php": 862,
            }))

        self.assertEqual(1, len(problems))


if __name__ == "__main__":
    unittest.main()
