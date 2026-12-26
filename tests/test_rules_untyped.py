import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import rules_local

PAGE = "assets/vue/presentation/pages/OrdersPage.vue"
TYPED = '<script setup lang="ts">\nconst a = 1;\n</script>\n'
UNTYPED = "<script setup>\nconst a = 1;\n</script>\n"


class UntypedFrontRuleTest(unittest.TestCase):
    def scan(self, files, config=None):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            subprocess.run(["git", "init", "-q"], cwd=root, check=True, capture_output=True)
            for path, text in files.items():
                (root / path).parent.mkdir(parents=True, exist_ok=True)
                (root / path).write_text(text, encoding="utf-8")
            problems = rules_local.PER_REPO["untyped-front"](directory, [], config or {})
            return [(path, why) for path, _, why in problems]

    def refused(self, files, config=None):
        return [path for path, _ in self.scan(files, config)]

    def test_a_javascript_file_is_refused_in_any_folder_of_assets(self):
        for path in ("assets/app.js", "assets/vue/application/useThing.js", "assets/vue/presentation/pages/new.test.js"):
            [(named, why)] = self.scan({path: ""})
            self.assertEqual(path, named)
            self.assertIn("TypeScript", why)
        self.assertEqual([], self.refused({"assets/vue/domain/cents.ts": "", "e2e/a.js": "", "assets/styles/a.css": ""}))

    def test_a_javascript_file_named_in_ignore_is_refused_too(self):
        path = "assets/stimulus_bootstrap.js"

        self.assertEqual([path], self.refused({path: ""}, {"ignore": [path], "allow": {"untyped-front": [path]}}))

    def test_a_component_without_a_typescript_setup_script_is_refused(self):
        for text in (UNTYPED, "<template><p /></template>\n", '<script lang="ts">\n</script>\n', UNTYPED + '<template><code lang="ts">lang="ts"</code></template>\n'):
            [(path, why)] = self.scan({PAGE: text})
            self.assertEqual(PAGE, path)
            self.assertIn('<script setup lang="ts">', why)
        self.assertEqual([], self.refused({PAGE: TYPED}))
        self.assertEqual([], self.refused({PAGE: '<script setup generic="Row extends Record<string, number>" lang="ts">\n</script>\n'}))
