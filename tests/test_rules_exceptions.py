import json
import sys
import unittest
from pathlib import Path


sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import rules_local


class RuleExceptionsTest(unittest.TestCase):
    def useless(self, files, *entries):
        return [why for _, _, why in rules_local.PER_REPO["restricted-exceptions"](".", files, {"restricted": list(entries)})]

    def entry(self, *allow, **more):
        return {"paths": ["src/*"], "pattern": "intdiv", "reason": "r", "allow": list(allow), **more}

    def test_an_exception_for_a_file_that_is_gone_or_no_longer_breaks_its_rule_is_refused(self):
        problems = self.useless([("src/A.php", "no division")], self.entry("src/A.php", "src/Gone.php"))
        self.assertEqual(2, len(problems))
        for path, problem in zip(("src/A.php", "src/Gone.php"), problems):
            self.assertIn(path, problem)
            self.assertIn("intdiv", problem)
        self.assertEqual(2, len(self.useless([], self.entry("src/A.php"), self.entry("src/B.php"))))

    def test_an_exception_is_judged_as_the_rule_judges(self):
        divides = "function a() {\n    intdiv(1, 2);\n}\n"
        self.assertEqual([], self.useless([("src/A.php", divides)], self.entry("src/A.php")))
        self.assertEqual(1, len(self.useless([("lib/A.php", divides)], self.entry("lib/A.php"))))
        self.assertEqual(1, len(self.useless([("src/A.php", divides + "// safe")], self.entry("src/A.php", unless="safe"))))
        per_method = self.entry("src/A.php", perMethod=True)
        self.assertEqual([], self.useless([("src/A.php", divides)], per_method))
        self.assertEqual(1, len(self.useless([("src/A.php", "intdiv(1, 2);\n")], per_method)))
        named = {**per_method, "pattern": "function a"}
        self.assertEqual(1, len(self.useless([("src/A.php", divides)], named)))
        self.assertEqual([], self.useless([("src/A.php", divides)], {**named, "withSignature": True}))

    def test_a_glob_exception_is_kept_by_one_file_that_breaks_the_rule(self):
        files = [("src/a/A.php", "clean"), ("src/a/B.php", "intdiv")]
        self.assertEqual([], self.useless(files, self.entry("src/a/*")))
        self.assertEqual(1, len(self.useless(files[:1], self.entry("src/a/*"))))

    def test_a_reason_has_its_exception(self):
        problems = self.useless([], self.entry(allowReasons={"src/A.php": "why"}))
        self.assertEqual(1, len(problems))
        self.assertIn("src/A.php", problems[0])
        self.assertIn("intdiv", problems[0])
        self.assertEqual([], self.useless([("src/A.php", "intdiv")], self.entry("src/A.php", allowReasons={})))
        self.assertEqual([], self.useless([], self.entry(), {"paths": ["src/*"], "pattern": "x", "reason": "r"}))

    def test_a_promoted_property_documented_with_a_stored_shape_is_refused(self):
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))

        def refused(text):
            return len(list(rules_local.PER_REPO["restricted"](".", [("src/Planning/Domain/Release.php", text)], config)))

        promoted = "    /**\n     * @param %s<array{label: string}> $steps\n     */\n    public function __construct(\n        #[ORM\\Column(options: ['default' => '[]'])]\n        private array $steps,\n    ) {\n    }\n"
        self.assertEqual(1, refused(promoted % "list"))
        self.assertEqual(1, refused(promoted % "array"))
        self.assertEqual(0, refused("    /**\n     * @param list<array{label: string}> $steps\n     */\n    public function plan(array $steps): void\n    {\n    }\n"))
        self.assertEqual(0, refused("    /** @param list<array{label: string}> $steps */\n    public function plan(array $steps): void\n    {\n    }\n\n    private array $steps = [];\n"))
