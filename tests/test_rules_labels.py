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

FR = "assets/vue/i18n/fr/ui.json"
YAML = "translations/exceptions+intl-icu.fr.yaml"
MAP = ".claude/skills/verify-mossytrunk/features/map.md"
SPEC = "e2e/tests/page.spec.js"


class DialogWordingRuleTest(unittest.TestCase):
    def dialog_wording(self, language_values):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            for language, values in language_values.items():
                target = root / "assets/vue/i18n" / language / "ui.json"
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_text(json.dumps(values), encoding="utf-8")
            return list(rules_local.PER_REPO["dialog-wording"](str(root), [], {}))

    def test_a_dialog_wording_that_says_ok_or_asks_are_you_sure_is_rejected(self):
        self.assertEqual(1, len(self.dialog_wording({"fr": {"confirm": {"action": " Confirmer ? "}}})))
        self.assertEqual(1, len(self.dialog_wording({"en": {"count": {"ok": "OK"}}})))
        self.assertEqual(1, len(self.dialog_wording({"fr": {"a": "Êtes-vous sûr de supprimer ?"}})))
        self.assertEqual(1, len(self.dialog_wording({"en": {"a": "Are you sure you want to delete it?"}})))

    def test_a_dialog_wording_with_a_verb_and_an_object_is_accepted(self):
        self.assertEqual([], self.dialog_wording({"fr": {"a": "Supprimer la commande", "b": "Conforme"}, "en": {"a": "Delete the order", "b": "Matches"}}))


class GoneLabelsRuleTest(unittest.TestCase):
    def scan(self, base, branch, mentions, git=True):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)

            def write(files):
                for path, content in files.items():
                    target = root / path
                    target.parent.mkdir(parents=True, exist_ok=True)
                    text = content if isinstance(content, str) else json.dumps(content, ensure_ascii=False)
                    target.write_text(text, encoding="utf-8")

            def run(*args):
                subprocess.run(["git", "-c", "user.name=t", "-c", "user.email=t@t", *args], cwd=root, check=True, capture_output=True)

            write(base)
            if git:
                run("init", "-q", "-b", "main")
                run("add", "-A")
                run("commit", "-qm", "base")
                run("checkout", "-qb", "feature")
            write(branch)
            write(mentions)
            with mock.patch.dict(os.environ, {"RULES_BASE": "main"}):
                return list(rules_local.PER_REPO["gone-labels"](str(root), [], {}))

    def lines(self, before, after, *mentions, path=MAP):
        return [line for _, line, _ in self.scan({FR: before}, {FR: after}, {path: "\n".join(mentions)})]

    def test_an_option_replaced_by_a_button_is_gone(self):
        before = {"types": {"createOption": "＋ Créer un type…"}, "suppliers": {"new": "Nouveau fournisseur…"}}
        after = {"types": {}, "suppliers": {"new": "Nouveau fournisseur"}}
        found = self.scan({FR: before}, {FR: after}, {
            MAP: "- `type-on-the-fly`: \"＋ Créer un type…\" in the product form.\n",
            ".claude/skills/verify-mossytrunk/steps/products-stock.mjs": "    await choose(form.getByRole('combobox', { name: 'Type' }), '＋ Créer un type…');\n",
            "e2e/tests/support/pick.js": "    await choose(page, supplier, 'Nouveau fournisseur…');\n    await form.getByRole('button', { name: 'Nouveau fournisseur' }).click();\n",
        })

        self.assertEqual(
            [(".claude/skills/verify-mossytrunk/features/map.md", 1), (".claude/skills/verify-mossytrunk/steps/products-stock.mjs", 1), ("e2e/tests/support/pick.js", 1)],
            sorted((path, line) for path, line, _ in found),
        )
        reasons = {path: why for path, _, why in found}
        self.assertIn("« Nouveau fournisseur… » is now « Nouveau fournisseur »", reasons["e2e/tests/support/pick.js"])
        self.assertIn("« ＋ Créer un type… » was removed", reasons[MAP])

    def test_a_reworded_sentence_with_a_parameter_is_gone(self):
        before = {"declared": "{period} marquée comme déclarée.", "withdrawn": "Déclaration de {periodLower} annulée."}
        after = {"declared": "Déclaration {period} marquée comme déclarée.", "withdrawn": "Déclaration {period} annulée."}

        self.assertEqual([1, 2], self.lines(
            before, after,
            "    await toast(/Déclaration de .* annulée/);",
            "Toast \"{période} marquée comme déclarée.\" and the slip moves on.",
            "    await toast(/^Déclaration .* annulée/);",
            "Toast \"Déclaration {période} marquée comme déclarée.\"",
        ))

    def test_a_quote_that_fills_a_gone_message_in_is_rejected(self):
        before = {"archived": "Produit « {name} » archivé : il n'est plus proposé à la saisie."}
        after = {"archived": "Produit « {name} » archivé."}

        self.assertEqual([1], self.lines(
            before, after,
            "Toast \"Produit « Verify Ortie » archivé : il n'est plus proposé à la saisie.\"",
            "Toast \"Produit « Verify Ortie » archivé.\"",
        ))

    def test_a_loose_template_of_the_branch_excuses_no_filled_in_quote(self):
        before = {"added": "Client « {name} » ajouté.", "ratio": "{ratio} de {turnover}"}
        after = {"added": "Client « {name} » enregistré.", "ratio": "{ratio} de {turnover}"}

        self.assertEqual([1, 2], self.lines(
            before, after,
            "Toast \"Client « Atelier de Verify » ajouté.\"",
            "await toast(/Client « Verify Atelier » ajouté\\./);",
        ))

    def test_a_message_with_one_word_of_its_own_matches_no_sentence(self):
        self.assertEqual([], self.lines({"pages": "{count} page"}, {}, "test('returns to the login page', async () => {});", path=SPEC))

    def test_only_the_reworded_plural_form_is_gone(self):
        before = {"counted": "{count} article compté | {count} articles comptés"}
        after = {"counted": "{count} article vérifié | {count} articles comptés"}

        self.assertEqual([1, 2], self.lines(
            before, after,
            "\"{count} article compté\"",
            "\"1 article compté\"",
            "\"{count} articles comptés\"",
            "\"3 articles comptés\"",
        ))

    def test_several_words_of_a_gone_message_name_it_unless_another_message_holds_them(self):
        before = {"sum": "Les lignes font bien {total}.", "kept": "Le total tombe juste."}
        after = {"sum": "Le compte y est : {total}.", "kept": "Le total tombe juste ici."}

        self.assertEqual([1], self.lines(before, after, "getByText('Les lignes font bien')", "getByText('total tombe juste')"))

    def test_an_absence_assertion_on_a_gone_label_is_rejected(self):
        self.assertEqual([1], self.lines(
            {"a": "Vider la sélection"}, {},
            "await expect(page.getByText('Vider la sélection')).toHaveCount(0);",
            path=SPEC,
        ))

    def test_a_looser_template_does_not_excuse_a_gone_label_quoted_whole(self):
        before = {"open": "Ouvrir {name}", "hint": "Ouvrir le design pour le décliner sur un autre format"}
        after = {"open": "Ouvrir {name}"}

        self.assertEqual([1], self.lines(
            before, after,
            "\"Ouvrir le design pour le décliner sur un autre format\"",
            "getByRole('button', { name: `Ouvrir ${name}` })",
        ))

    def test_a_wording_that_moved_or_stays_in_another_message_is_not_gone(self):
        found = self.scan(
            {FR: {"old": {"add": "Ajouter une ligne", "save": "Enregistrer la saisie"}}},
            {FR: {}, "assets/vue/i18n/fr/other.json": {"new": {"add": "Ajouter une ligne", "save": "Enregistrer la saisie en cours"}}},
            {MAP: "\"Ajouter une ligne\" then \"Enregistrer la saisie\""},
        )

        self.assertEqual([], found)

    def test_a_correction_in_the_working_tree_is_seen(self):
        self.assertEqual([], self.lines({"a": "Ancien libellé"}, {"a": "Nouveau libellé"}, "\"Nouveau libellé\""))

    def test_a_single_word_or_a_parameter_name_is_not_a_mention(self):
        before = {"example": "Ex. Commission Etsy", "copy": "{link} copié", "ok": "OK"}
        after = {"ok": "Conforme"}

        self.assertEqual([4], self.lines(
            before, after,
            "\"Commission\" and /Commission/ and /Etsy/",
            "\"{link}\" and \"link\"",
            "'OKAY'",
            "button \"OK\"",
        ))

    def test_apostrophes_escaped_quotes_and_hard_spaces_are_the_same_wording(self):
        before = {"a": "L’article n’est plus là\u00a0: retirez-le"}
        mentions = ["getByText('L\\'article n\\'est plus là : retirez-le')", "\"L’article n'est plus là\u202f: retirez-le\""]

        self.assertEqual([1, 2], self.lines(before, {}, *mentions))
        self.assertEqual([], self.lines(before, {"b": "L'article n'est plus là : retirez-le"}, *mentions))

    def test_a_yaml_message_counts_each_case_of_its_select(self):
        before = "shared:\n    not_found: '{subject, select, order {La commande n''existe plus.} other {Cet élément n''existe plus.}}'\n"
        after = "shared:\n    not_found: '{subject, select, order {La commande a disparu.} other {Cet élément n''existe plus.}}'\n"
        found = self.scan({YAML: before}, {YAML: after}, {MAP: "\"La commande n'existe plus.\"\n\"Cet élément n'existe plus.\""})

        self.assertEqual([(MAP, 1)], [(path, line) for path, line, _ in found])

    def test_a_typed_yaml_parameter_is_filled_in(self):
        before = "shared:\n    dated: 'La facture est datée du {date, date, short}.'\n"
        found = self.scan({YAML: before}, {YAML: "shared: {}\n"}, {MAP: "\"La facture est datée du 3 mai 2026.\""})

        self.assertEqual([(MAP, 1)], [(path, line) for path, line, _ in found])

    def test_nothing_is_reported_without_a_base_or_a_message_change(self):
        message = {FR: {"a": "Ancien libellé"}}

        self.assertEqual([], self.scan(message, {FR: {}}, {MAP: "\"Ancien libellé\""}, git=False))
        self.assertEqual([], self.scan(message, {}, {MAP: "\"Libellé inconnu\""}))


if __name__ == "__main__":
    unittest.main()
