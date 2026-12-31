import json
import os
import signal
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path

ROOT = Path(__file__).parents[1]
sys.path.insert(0, str(ROOT / "bin"))
import gate
from tests.test_verify import VerifyTest

CHECK_SH = Path(__file__).parents[1] / ".claude/skills/verify-mossytrunk-invariants/check.sh"

FAKE_DOCKER = """#!/bin/sh
echo "$COMPOSE_PROJECT_NAME $*" >> "$CALLS"
case "$*" in *" run "*)
  trap 'exit 0' INT TERM HUP
  while [ -e "$HOLD" ]; do sleep 0.05; done ;;
esac
"""


class GateSettingsTest(unittest.TestCase):
    settings = json.loads((ROOT / "rules.json").read_text())["gate"]

    def steps(self, path):
        return {name: command for name, command, _ in gate.steps([path], ["phpstan"], [], [], self.settings, "base", "4", ROOT)}

    def test_the_stock_and_order_promises_run_for_their_folders_and_their_script_only(self):
        for path in (
            "src/Stock/Domain/A.php", "src/Stock/Application/B/C.php", "src/Order/Domain/A.php", "src/Order/Application/A.php",
            "src/Purchasing/Domain/A.php", "src/Purchasing/Application/A.php", "src/Discount/Domain/A.php",
            "src/Product/Application/MoveVariant/A.php", "src/Product/Application/Variants/A.php", "src/Product/Application/UpdateCategory/A.php",
            "src/Product/Application/UpdateProduct/A.php", "src/Product/Application/BatchUpdateProducts/A.php",
            "src/Product/Application/OfferedVariants.php", "src/Product/Application/CategoryFormats.php", "src/Product/Domain/A.php",
            "src/Product/Infrastructure/Persistence/Doctrine/DoctrineVariantRelabelling.php", "src/Shared/Domain/VariantLabel.php",
            "src/Design/Application/AddDesignVariant/A.php", "src/Design/Application/RenameDesignVariant/A.php",
            "src/Design/Application/RemoveDesignVariant/A.php", "src/Integration/Application/ImportSales/A.php",
            "src/Shared/Infrastructure/Persistence/Doctrine/A.php", "migrations/Version1.php",
            ".claude/skills/verify-mossytrunk-invariants/check.sh",
        ):
            with self.subTest(path):
                self.assertIn("invariants", self.steps(path))
        for path in ("src/Planning/Domain/A.php", "src/Product/Application/CreateProduct/A.php", "docs/a.md"):
            with self.subTest(path):
                self.assertNotIn("invariants", self.steps(path))

    def test_the_front_and_the_layout_check_run_the_layout_specs(self):
        for path in ("assets/vue/a.ts", "e2e/tests/support/layout.ts", "e2e/tests/support/layout-known.json", "e2e/tests/support/measure.ts", "e2e/tests/layout.spec.ts"):
            with self.subTest(path):
                specs = self.steps(path)["e2e"][2]
                self.assertIn("tests/layout.spec.ts", specs)
                self.assertIn("tests/layout-measure.spec.ts", specs)


class InvariantsStackTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)
        (self.root / "docker").write_text(FAKE_DOCKER)
        (self.root / "docker").chmod(0o755)
        self.hold = self.root / "hold"
        self.hold.touch()

    def start(self, calls):
        env = dict(os.environ, PATH="%s:%s" % (self.root, os.environ["PATH"]), CALLS=str(self.root / calls), HOLD=str(self.hold))
        process = subprocess.Popen(
            ["sh", str(CHECK_SH)],
            env=env,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            start_new_session=True,
            preexec_fn=lambda: signal.signal(signal.SIGINT, signal.SIG_DFL),
        )
        self.addCleanup(process.wait)
        self.addCleanup(self.hold.unlink, missing_ok=True)
        deadline = time.monotonic() + 10
        while " run " not in self.read(calls):
            self.assertLess(time.monotonic(), deadline)
            time.sleep(0.02)
        return process

    def read(self, calls):
        path = self.root / calls
        return path.read_text() if path.exists() else ""

    def projects(self, calls):
        return {line.split()[0] for line in self.read(calls).splitlines() if " compose " in line}

    def test_two_runs_at_once_each_have_their_own_stack_and_remove_all_of_it(self):
        runs = {calls: self.start(calls) for calls in ("first", "second")}
        self.hold.unlink()
        for calls, process in runs.items():
            self.assertEqual(0, process.wait(10))
            self.assertIn("down --volumes --remove-orphans", self.read(calls).splitlines()[-1])
        self.assertEqual(1, len(self.projects("first")))
        self.assertTrue(self.projects("first").isdisjoint(self.projects("second")))

    def test_an_interrupted_run_removes_its_stack_and_starts_nothing_else(self):
        for sent in (signal.SIGINT, signal.SIGTERM, signal.SIGHUP):
            with self.subTest(sent.name):
                self.hold.touch()
                process = self.start(sent.name)
                os.killpg(process.pid, sent)
                self.assertNotEqual(0, process.wait(10))
                calls = self.read(sent.name)
                self.assertEqual(1, calls.count(" run "))
                self.assertIn(" down ", calls.splitlines()[-1])


if __name__ == "__main__":
    unittest.main()
