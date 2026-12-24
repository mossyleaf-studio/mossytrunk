import json
import sys
import tempfile
import unittest
from pathlib import Path


sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import rules_local

NOT_FOUND = "shared.not_found"
MERGE = "purchasing.supplier_orders_not_mergeable"


def messages(not_found="order {Order} other {Item}", merge="same_order {same} other {{reason}}"):
    return (
        "shared:\n    not_found: '{subject, select, %s} not found ({id}).'\n"
        "purchasing:\n    supplier_orders_not_mergeable: 'No: {reason, select, %s}.'\n" % (not_found, merge)
    )


MERGE_PHP = """<?php
final class Merge
{
    public function assertPossible(): void
    {
        $obstacle = $this->mergeObstacleWith();
        throw new NotMergeable($obstacle);
    }

    private function mergeObstacleWith(): ?string
    {
        return match (true) {
            $this->a === $this->b, $this->c() => 'same_order',
            default => null,
        };
    }
}
"""

CONFIG = {
    NOT_FOUND + ".subject": {
        "thrownBy": "src/NotFound.php",
        "sources": [{"call": "new NotFound", "argument": 1}],
    },
    MERGE + ".reason": {
        "thrownBy": "src/NotMergeable.php",
        "sources": [{"match": "src/Merge.php::mergeObstacleWith"}, {"call": "new NotMergeable", "argument": 1}],
        "forwards": ["src/Merge.php::$obstacle"],
    },
}

SOURCES = {
    "src/NotFound.php": "parent::__construct('shared.not_found', ['subject' => $subject]);",
    "src/NotMergeable.php": "parent::__construct('%s', ['reason' => $reason]);" % MERGE,
    "src/Merge.php": MERGE_PHP,
    "src/Orders.php": "<?php\nthrow new NotFound('order', (string) $id);\n",
}


class SelectValuesRuleTest(unittest.TestCase):
    def found(self, fr=None, en=None, sources=None, config=None):
        with tempfile.TemporaryDirectory() as root:
            (Path(root) / "translations").mkdir()
            for language, text in (("fr", fr), ("en", en)):
                (Path(root) / "translations" / ("exceptions+intl-icu.%s.yaml" % language)).write_text(text or messages(), encoding="utf-8")
            files = list({**SOURCES, **(sources or {})}.items())
            rule = rules_local.PER_REPO["select-values"]
            return [(path, why) for path, _, why in rule(root, files, {"selectValues": config or CONFIG})]

    def test_values_that_all_have_their_case_pass(self):
        self.assertEqual([], self.found())

    def test_a_value_without_a_case_names_the_message_the_language_the_value_and_the_file(self):
        found = self.found(en=messages(not_found="order {Order} other {Item}"), sources={"src/Lines.php": "new NotFound('order_line', $id)"})
        self.assertEqual(["src/Lines.php"] * 2, [path for path, _ in found])
        for language, (_, why) in zip(("en", "fr"), found):
            for part in (NOT_FOUND, "(%s)" % language, "`order_line`", "src/Lines.php"):
                self.assertIn(part, why)

    def test_a_case_never_passed_names_the_message_the_language_the_case_and_the_translation_file(self):
        found = self.found(fr=messages(not_found="order {Order {id}} ghost {Ghost} other {Item}"), sources={"tests/GhostTest.php": "new NotFound('ghost', $id)"})
        self.assertEqual(["translations/exceptions+intl-icu.fr.yaml"], [path for path, _ in found])
        for part in (NOT_FOUND, "(fr)", "`ghost`"):
            self.assertIn(part, found[0][1])

    def test_a_case_added_to_the_wrong_message_reports_both(self):
        wrong = messages(merge="same_order {same} customer {Customer} other {{reason}}")
        found = self.found(fr=wrong, en=wrong, sources={"src/Customers.php": "new NotFound('customer', $id)"})
        self.assertEqual(2, sum(NOT_FOUND in why and "no `customer` case" in why for _, why in found))
        self.assertEqual(2, sum(MERGE in why and "`customer` is never passed" in why for _, why in found))
        self.assertEqual(4, len(found))

    def test_a_message_without_declaration_fails(self):
        found = self.found(config={NOT_FOUND + ".subject": CONFIG[NOT_FOUND + ".subject"]})
        self.assertEqual(2, len(found))
        self.assertTrue(all(MERGE in why and "selectValues" in why for _, why in found))

    def test_a_value_the_check_cannot_read_fails(self):
        for expression in ("$kind", "$ok ? 'order' : 'order'", "self::KIND", "subject: 'order'"):
            found = self.found(sources={"src/Other.php": "new NotFound(%s, $id)" % expression})
            self.assertEqual(["src/Other.php"], [path for path, _ in found], expression)
            self.assertIn("cannot read", found[0][1])

    def test_another_thrower_of_a_declared_message_fails(self):
        found = self.found(sources={"src/Other.php": "parent::__construct('shared.not_found', ['subject' => 'zzz']);"})
        self.assertEqual(["src/Other.php"], [path for path, _ in found])

    def test_a_declaration_that_matches_nothing_fails(self):
        entry = CONFIG[NOT_FOUND + ".subject"]
        for stale in (
            {"sources": entry["sources"] + [{"call": "Related::in", "argument": 3}]},
            {"sources": entry["sources"] + [{"enum": "src/Gone.php"}]},
            {"forwards": ["src/Orders.php::$kind"]},
            {"thrownBy": "src/Gone.php"},
        ):
            found = self.found(config={**CONFIG, NOT_FOUND + ".subject": {**entry, **stale}})
            self.assertTrue(found, stale)
        found = self.found(config={**CONFIG, "shared.gone.subject": entry})
        self.assertTrue(any(path == "rules.json" and "matches no message" in why for path, why in found))

    def test_the_cases_of_an_enum_and_the_fields_of_a_connector_are_values(self):
        sources = {
            "src/Kind.php": "enum Kind: string\n{\n    case Order = 'order';\n}\n",
            "src/Connector.php": "new ServiceField('order', 'a', pattern: '/^[)(,]$/'), new ServiceField('token', 'b', secret: true)",
        }
        config = {**CONFIG, NOT_FOUND + ".subject": {"thrownBy": "src/NotFound.php", "sources": [{"enum": "src/Kind.php"}]}}
        self.assertEqual([], self.found(sources=sources, config=config))
        config[NOT_FOUND + ".subject"]["sources"] = [{"fields": "src/*", "secret": True}]
        found = self.found(sources=sources, config=config)
        self.assertIn("no `token` case", found[0][1])
        self.assertIn("`order` is never passed", "".join(why for _, why in found))

    def test_a_collaborator_is_read_under_any_name(self):
        config = {**CONFIG, NOT_FOUND + ".subject": {"thrownBy": "src/NotFound.php", "sources": [{"method": "get", "of": "WorkspaceScope", "named": "scope", "argument": 3}]}}
        sources = {"src/Repository.php": "$this->scope->get(Order::class, $id, 'order');"}
        self.assertEqual([], self.found(sources=sources, config=config))
        sources["src/Second.php"] = "function __construct(private WorkspaceScope $rows) {} $this->rows->get(Order::class, $id, 'ghost');"
        self.assertEqual(["src/Second.php"] * 2, [path for path, _ in self.found(sources=sources, config=config)])

    def test_a_call_is_read_however_it_is_written(self):
        config = {**CONFIG, NOT_FOUND + ".subject": {"thrownBy": "src/NotFound.php", "sources": [
            {"call": "new NotFound", "argument": 1},
            {"method": "get", "of": "Credentials", "named": "credentials", "argument": 1},
        ]}}
        for call in (
            "$opened->credentials->get('ghost')",
            "$credentials?->get('ghost')",
            "$this->credentials()->get('ghost')",
            "$this->credentials\n    ->get('ghost')",
            "new \\App\\Shared\\Domain\\Exception\\NotFound('ghost', $id)",
        ):
            sources = {"src/Reader.php": "$this->credentials->get('order');", "src/Other.php": call}
            found = self.found(sources=sources, config=config)
            self.assertEqual(["src/Other.php"] * 2, [path for path, _ in found], call)

    def test_each_select_of_a_message_needs_every_value(self):
        twice = messages(not_found="order {Order} other {Item}} is {subject, select, other {gone}")
        found = self.found(fr=twice)
        self.assertEqual(1, len(found))
        self.assertIn("(fr) has no `order` case", found[0][1])

    def test_the_repository_passes(self):
        root = Path(__file__).parents[1]
        config = json.loads((root / "rules.json").read_text(encoding="utf-8"))
        files = [(path.relative_to(root).as_posix(), path.read_text(encoding="utf-8")) for path in (root / "src").rglob("*.php")]
        self.assertEqual([], list(rules_local.PER_REPO["select-values"](str(root), files, config)))
