import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import rules_local


class RefusalRulesTest(unittest.TestCase):
    REFUSALS = [
        ("src/Order/Domain/Exception/InvalidOrder.php", "<?php\nabstract class InvalidOrder extends DomainException\n{\n}\n"),
        ("src/Order/Domain/Exception/EmptyOrder.php", "<?php\nfinal class EmptyOrder extends InvalidOrder\n{\n}\n"),
    ]

    def proven(self, unit, allowed=None, functional=""):
        with tempfile.TemporaryDirectory() as directory:
            target = Path(directory, "tests/Functional/OrderTest.php")
            target.parent.mkdir(parents=True)
            target.write_text(functional, encoding="utf-8")
            files = self.REFUSALS + [("tests/Unit/OrderTest.php", unit)]
            return list(rules_local.rule_refusal_proven(directory, files, {"unprovenRefusals": allowed or {}}))

    def test_a_refusal_named_by_a_unit_test_is_proven(self):
        for unit in (
            "$this->expectException(EmptyOrder::class);",
            "$this->expectExceptionObject(new EmptyOrder());",
            "yield 'empty' => [new EmptyOrder()];",
            "} catch (EmptyOrder $refusal) {",
        ):
            self.assertEqual([], self.proven(unit), unit)

    def test_an_import_does_not_prove_a_refusal(self):
        problems = self.proven("use App\\Order\\Domain\\Exception\\EmptyOrder;\n")

        self.assertEqual(["src/Order/Domain/Exception/EmptyOrder.php"], [path for path, _, _ in problems])

    def test_an_unproven_refusal_is_allowed_with_a_reason_and_the_test_naming_it(self):
        entry = {"EmptyOrder": {"reason": "thrown by a handler", "test": "tests/Functional/OrderTest.php"}}

        self.assertEqual([], self.proven("", entry, "$this->expectException(EmptyOrder::class);"))
        self.assertEqual(1, len(self.proven("", entry, "")))
        self.assertEqual(1, len(self.proven("new EmptyOrder()", entry, "new EmptyOrder()")))

    def test_an_abstract_refusal_is_never_expected(self):
        precise = [("tests/Unit/OrderTest.php", "$this->expectException(EmptyOrder::class);"), ("tests/Support/DomainExceptions.php", "catch (InvalidOrder $e)")]
        vague = "$this->expectException(InvalidOrder::class);\ncatch (\\RuntimeException | InvalidOrder $e) {}\n"

        self.assertEqual([], list(rules_local.rule_precise_refusal("", self.REFUSALS + precise, {})))
        self.assertEqual([1, 2], [line for _, line, _ in rules_local.rule_precise_refusal("", self.REFUSALS + [("tests/Unit/OrderTest.php", vague)], {})])

    UNIT = "tests/Unit/Order/OrderTest.php"
    APPLICATION = "tests/Functional/Order/Application/OrderUseCasesTest.php"
    NOT_FOUND = ("src/Shared/Domain/Exception/NotFound.php", "<?php\nfinal class NotFound extends DomainException\n{\n}\n")

    def run_rule(self, name, files, config=None):
        return list(rules_local.PER_REPO[name](".", self.REFUSALS + [self.NOT_FOUND] + files, config or {}))

    def test_a_refusal_is_asserted_in_one_layer(self):
        unit = (self.UNIT, "new EmptyOrder(); new NotFound();")
        api = ("tests/Functional/Order/Presentation/OrderApiTest.php", "new EmptyOrder();")
        both = [unit, (self.APPLICATION, "$this->expectException(EmptyOrder::class); new NotFound();")]
        entry = {"layeredRefusals": {"EmptyOrder": "the handler saves nothing"}}

        self.assertEqual([], self.run_rule("layered-refusal", [unit, api]))
        self.assertEqual([self.APPLICATION], [path for path, _, _ in self.run_rule("layered-refusal", both)])
        self.assertEqual([], self.run_rule("layered-refusal", both, entry))
        self.assertEqual(["rules.json"], [path for path, _, _ in self.run_rule("layered-refusal", [unit], entry)])

    def test_a_refusal_has_one_owner(self):
        one = (self.UNIT, "new EmptyOrder(); new NotFound();")
        two = [one, ("tests/Unit/Order/BasketTest.php", "EmptyOrder::class; new NotFound();")]

        self.assertEqual([], self.run_rule("refusal-owner", [one]))
        self.assertEqual(1, len(self.run_rule("refusal-owner", two)))
        self.assertEqual([], self.run_rule("refusal-owner", two, {"refusalOwners": {"EmptyOrder": 2}}))
        self.assertEqual(["rules.json"], [path for path, _, _ in self.run_rule("refusal-owner", [one], {"refusalOwners": {"EmptyOrder": 2}})])

    def test_an_isolation_test_lives_in_the_shared_one(self):
        method = "public function testAnOrderOfAnotherWorkspaceIsHidden(): void {}\n"
        shared = [("tests/Functional/Identity/Application/WorkspaceFiltersTest.php", method)]
        own = [(self.APPLICATION, method)]
        entry = {"isolationTests": {"OrderUseCasesTest::testAnOrderOfAnotherWorkspaceIsHidden": "foreign id given to a creation"}}

        self.assertEqual([], self.run_rule("isolation-test", shared))
        self.assertEqual([(self.APPLICATION, 1)], [(path, line) for path, line, _ in self.run_rule("isolation-test", own)])
        self.assertEqual([], self.run_rule("isolation-test", own, entry))
        self.assertEqual(["rules.json"], [path for path, _, _ in self.run_rule("isolation-test", shared, entry)])
