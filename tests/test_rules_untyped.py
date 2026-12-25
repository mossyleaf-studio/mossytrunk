import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import rules_local

PAGE = "assets/vue/presentation/pages/OrdersPage.vue"
TYPED = '<script setup lang="ts">\nconst a = 1;\n</script>\n'
UNTYPED = "<script setup>\nconst a = 1;\n</script>\n"
NONE = object()


class UntypedFrontRuleTest(unittest.TestCase):
    def scan(self, files, listed=(), base=NONE):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)

            def run(*args):
                subprocess.run(["git", "-c", "user.name=t", "-c", "user.email=t@t", *args], cwd=root, check=True, capture_output=True)

            if base is not NONE:
                (root / "rules.json").write_text(json.dumps({} if base is None else {"untypedFront": base}), encoding="utf-8")
                run("init", "-q", "-b", "main")
                run("add", "-A")
                run("commit", "-qm", "base")
                run("checkout", "-qb", "feature")
            with mock.patch.dict(os.environ, {"RULES_BASE": "main"}):
                problems = rules_local.PER_REPO["untyped-front"](directory, list(files.items()), {"untypedFront": list(listed)})
                return [(path, why) for path, _, why in problems]

    def refused(self, files, listed=(), base=NONE):
        return [path for path, _ in self.scan(files, listed, base)]

    def test_a_javascript_file_is_refused_in_any_folder_of_assets(self):
        for path in ("assets/app.js", "assets/vue/application/useThing.js", "assets/vue/presentation/pages/new.test.js"):
            [(named, why)] = self.scan({path: ""})
            self.assertEqual(path, named)
            self.assertIn("TypeScript", why)
            self.assertEqual([], self.refused({path: ""}, [path]))
        self.assertEqual([], self.refused({"assets/vue/domain/cents.ts": "", "e2e/a.js": "", "assets/styles/a.css": ""}))

    def test_a_component_without_a_typescript_script_is_refused(self):
        for text in (UNTYPED, "<template><p /></template>\n", UNTYPED + '<template><code lang="ts">lang="ts"</code></template>\n'):
            [(path, why)] = self.scan({PAGE: text})
            self.assertEqual(PAGE, path)
            self.assertIn('<script setup lang="ts">', why)
            self.assertEqual([], self.refused({PAGE: text}, [PAGE]))
        self.assertEqual([], self.refused({PAGE: TYPED}))
        self.assertEqual([], self.refused({PAGE: '<script setup generic="Row extends Record<string, number>" lang="ts">\n</script>\n'}))

    def test_a_listed_file_converted_renamed_or_deleted_leaves_no_entry(self):
        for files in ({PAGE: TYPED}, {}, {"assets/vue/a.ts": ""}):
            [(path, why)] = self.scan(files, [PAGE])
            self.assertEqual("rules.json", path)
            self.assertIn(PAGE, why)
            self.assertIn("remove it", why)

    def test_the_list_only_shrinks(self):
        old, new = "assets/old.js", "assets/new.js"
        [(path, why)] = self.scan({new: ""}, [new], base=[old])
        self.assertEqual("rules.json", path)
        self.assertIn(new, why)
        self.assertEqual([], self.refused({old: ""}, [old], base=[old, new]))
        self.assertEqual([], self.refused({new: ""}, [new], base=None))
        self.assertEqual([], self.refused({new: ""}, [new]))
