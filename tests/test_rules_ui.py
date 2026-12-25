import tempfile
import subprocess
import json
import os
import sys
import unittest
from pathlib import Path


sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import rules_local


class UiComponentRulesTest(unittest.TestCase):
    def restricted_in_repo(self, path, text):
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        return list(rules_local.PER_REPO["restricted"](".", [(path, text)], config))

    def vue(self, rule, text, config=None, path="assets/vue/presentation/components/a/A.vue"):
        return list(rules_local.PER_REPO[rule](".", [(path, text)], config or {}))

    def test_a_paginated_table_says_when_its_load_failed(self):
        path = "assets/vue/presentation/components/notes/NoteList.vue"
        bare = '<DataTable remember-page dense v-else :items="notes">\n</DataTable>\n'
        guarded = '<DataTable remember-page :error="error" :items="notes" @retry="emit(\'retry\')">\n</DataTable>\n'
        self.assertEqual(1, len(self.restricted_in_repo(path, bare)))
        self.assertEqual([], self.restricted_in_repo(path, guarded))
        self.assertEqual([], self.restricted_in_repo("assets/vue/presentation/components/orders/OrderLines.vue", bare))
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        entry = next(entry for entry in config["restricted"] if "DataTable" in entry["pattern"])
        self.assertEqual(set(entry["allow"]), set(entry["allowReasons"]))
        self.assertTrue(all(os.path.isfile(Path(__file__).parents[1] / path) for path in entry["allow"]))

    def test_a_pop_in_and_a_date_come_from_their_component(self):
        path = "assets/vue/presentation/components/notes/NoteList.vue"
        for own in ("import { DialogRoot } from 'reka-ui';\n", "import {\n    Label,\n    AlertDialogContent,\n} from 'reka-ui';\n", "<dialog open />\n", '<div role="dialog" />\n', "import { DatePickerRoot } from 'reka-ui';\n", "import { DateRangePickerRoot, Label } from 'reka-ui';\n", "import { CalendarRoot } from 'reka-ui';\n", '<input type="date">\n'):
            self.assertEqual(1, len(self.restricted_in_repo(path, own)), own)
        self.assertEqual([], self.restricted_in_repo(path, "import { CalendarDays } from '@lucide/vue';\nimport { Label } from 'reka-ui';\nimport BaseModal from '../ui/BaseModal.vue';\n"))
        self.assertEqual([], self.restricted_in_repo("assets/vue/presentation/components/ui/BaseModal.vue", "import { DialogRoot } from 'reka-ui';\n"))
        self.assertEqual([], self.restricted_in_repo("assets/vue/presentation/components/ui/BaseDatePicker.vue", "import { DatePickerRoot } from 'reka-ui';\n"))

    def test_a_form_component_reports_its_unsaved_input(self):
        form = "assets/vue/presentation/components/a/AForm.vue"
        composable = ("assets/vue/application/useDraft.ts", "export function useDraft() { useFormDirty(dirty, source); }\n")

        def scan(text, config=None):
            return list(rules_local.PER_REPO["form-dirty"](".", [(form, text), composable], config or {}))

        self.assertEqual(1, len(scan("<script setup>\nconst name = ref('');\n</script>\n")))
        self.assertEqual([], scan("<script setup>\nuseFormDirty(dirty, () => name.value);\n</script>\n"))
        self.assertEqual([], scan("<script setup>\nconst draft = useDraft();\n</script>\n"))
        self.assertEqual([], scan("<template />\n", {"formDirty": {form: "reason"}}))
        for folder in ("application", "presentation/composables"):
            moved = ("assets/vue/%s/useDraft.ts" % folder, "export function useDraft() { useDirtyReport(dirty); }\n")
            self.assertEqual([], list(rules_local.PER_REPO["form-dirty"](".", [(form, "useDraft();\n"), moved], {})), folder)
        history = [("assets/vue/presentation/components/a/PriceHistory.vue", "<template><form /></template>\n")]
        self.assertEqual(1, len(list(rules_local.PER_REPO["form-dirty"](".", history, {}))))
        self.assertEqual(1, len(scan("useFormDirty(a, b)\n", {"formDirty": {form: "reason"}})))

    def test_only_a_listed_js_file_stays_in_a_converted_folder(self):
        entries = json.loads((Path(__file__).parents[1] / "rules.json").read_text())["jsInConvertedFolder"]
        self.assertEqual(["assets/vue/i18n/index.js", "assets/vue/i18n/locale.js"], sorted(entries))
        self.assertTrue(all(entries.values()))

        def converted(*paths):
            files = [(path, "") for path in ("assets/vue/i18n/useDate.ts", *paths)]
            return [path for path, _, _ in rules_local.PER_REPO["converted-folder"](".", files, {"jsInConvertedFolder": entries})]

        self.assertEqual([], converted(*entries))
        self.assertEqual(["rules.json"], converted("assets/vue/i18n/index.js"))

    def test_the_browser_tests_take_no_javascript_file_but_a_listed_one(self):
        entries = json.loads((Path(__file__).parents[1] / "rules.json").read_text())["jsInBrowserTests"]
        self.assertEqual(["e2e/soak.config.js"], list(entries))

        def scan(*paths):
            with tempfile.TemporaryDirectory() as root:
                subprocess.run(["git", "init", "-q"], cwd=root, check=True)
                for path in (".gitignore", *paths):
                    target = Path(root, path)
                    target.parent.mkdir(parents=True, exist_ok=True)
                    target.write_text("e2e/playwright-report/\n" if path == ".gitignore" else "")
                return [path for path, _, _ in rules_local.PER_REPO["browser-tests-typed"](root, [], {"jsInBrowserTests": entries})]

        ignored = ("e2e/playwright-report/index.js", "e2e/node_modules/a/index.js")
        self.assertEqual([], scan("e2e/soak.config.js", "e2e/tests/a.spec.ts", *ignored))
        added = ["e2e/c.cjs", "e2e/tests/a.spec.js", "e2e/tests/support/b.mjs"]
        self.assertEqual(added, sorted(scan("e2e/soak.config.js", *added)))
        self.assertEqual(["rules.json"], scan("e2e/tests/a.spec.ts"))

    def test_tables_go_through_data_table(self):
        self.assertEqual(1, len(self.vue("data-table", "<template><table /></template>")))
        self.assertEqual([], self.vue("data-table", "<template><table /></template>", path="assets/vue/presentation/components/ui/DataTable.vue"))
        self.assertEqual([], self.vue("data-table", "<template><DataTable /></template>"))
        path = "assets/vue/presentation/components/a/A.vue"
        self.assertEqual([], self.vue("data-table", "<template><table /></template>", {"dataTable": {path: "editable lines"}}))
        self.assertEqual(1, len(self.vue("data-table", "<template><div /></template>", {"dataTable": {path: "editable lines"}})))

    def test_a_list_goes_through_data_table_or_says_why(self):
        rows = '<template><ul><li\n    :class="a > b ? c : d"\n    v-for="note in notes" /></ul></template>'
        self.assertEqual(1, len(self.vue("plain-list", rows)))
        self.assertEqual([], self.vue("plain-list", "<template><ul><li>One</li></ul><p v-for=\"a in b\" /></template>"))
        path = "assets/vue/presentation/components/a/A.vue"
        self.assertEqual([], self.vue("plain-list", rows, {"plainList": {path: "navigation"}}))
        self.assertEqual(1, len(self.vue("plain-list", "<template><div /></template>", {"plainList": {path: "navigation"}})))

    def test_a_table_is_given_its_rows(self):
        path = "assets/vue/presentation/components/orders/OrderLines.vue"
        self.assertEqual(1, len(self.restricted_in_repo(path, "<DataTable fit dense>\n</DataTable>\n")))
