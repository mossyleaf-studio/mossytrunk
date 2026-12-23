import subprocess
import tempfile
import unittest
from pathlib import Path

SCRIPT = Path(__file__).parents[1] / "bin" / "changed-lines"
BODY = "".join("line %d\n" % number for number in range(20))


class ChangedLinesTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)
        self.git("init", "-q", "-b", "main")
        self.write("src/Stock/Domain/StockItem.php", BODY)
        self.commit()
        self.git("checkout", "-qb", "feature")

    def git(self, *args, root=None):
        command = ["git", "-c", "user.name=t", "-c", "user.email=t@t", *args]
        return subprocess.run(command, cwd=root or self.root, check=True, capture_output=True, text=True).stdout.strip()

    def write(self, path, content):
        (self.root / path).parent.mkdir(parents=True, exist_ok=True)
        (self.root / path).write_text(content)

    def commit(self):
        self.git("add", "-A")
        self.git("commit", "-qm", "change", "--allow-empty")

    def changed(self, base="main", *files, root=None):
        return subprocess.run([str(SCRIPT), base, *files], cwd=root or self.root, capture_output=True, text=True)

    def test_only_the_lines_added_or_changed_in_src_are_listed(self):
        self.write("src/Stock/Domain/StockItem.php", BODY.replace("line 7\n", "changed\n"))
        self.write("src/Order/Domain/Exception/OrderClosed.php", "exception\n")
        self.write("tests/Unit/StockItemTest.php", "test\n")
        self.commit()
        output = self.changed().stdout
        self.assertIn("\n@@ -8 +8 @@", output)
        self.assertIn("\n+changed", output)
        self.assertEqual(1, output.count("diff --git a/src/Stock/Domain/StockItem.php b/src/Stock/Domain/StockItem.php"))
        self.assertEqual(1, output.count("diff --git"))

    def test_only_the_changed_lines_of_a_moved_file_are_listed(self):
        (self.root / "src/Stock/Domain/StockItem.php").unlink()
        self.write("src/Shared/Domain/StockItem.php", BODY.replace("line 7\n", "changed\n"))
        self.commit()
        output = self.changed().stdout
        self.assertIn("b/src/Shared/Domain/StockItem.php", output)
        self.assertEqual(1, output.count("\n@@ "))

    def test_only_the_named_files_and_folders_are_kept(self):
        for path in ("src/Stock/Domain/StockItem.php", "src/Stock/Domain/StockItems.php", "src/Order/Domain/Order.php", "src/Design/Domain/Design.php"):
            self.write(path, "changed\n")
        self.commit()
        output = self.changed("main", "src/Stock/Domain/StockItem.php", "src/Order/").stdout
        self.assertEqual(
            ["+++ b/src/Order/Domain/Order.php", "+++ b/src/Stock/Domain/StockItem.php"],
            [line for line in output.splitlines() if line.startswith("+++")],
        )

    def test_a_named_file_that_moved_counts_only_for_its_changed_lines(self):
        (self.root / "src/Stock/Domain/StockItem.php").unlink()
        self.write("src/Shared/Domain/StockItem.php", BODY.replace("line 7\n", "changed\n"))
        self.commit()
        self.assertEqual(1, self.changed("main", "src/Shared/Domain/StockItem.php").stdout.count("\n+changed"))
        self.assertNotIn("+line", self.changed("main", "src/Shared/Domain/StockItem.php").stdout)

    def test_a_named_file_without_a_changed_line_fails(self):
        self.write("src/Order/Domain/Order.php", "changed\n")
        self.commit()
        for path in ("src/Stock/Domain/StockItem.php", "src/Order/Domain/Ordr.php"):
            result = self.changed("main", "src/Order/Domain/Order.php", path)
            self.assertNotEqual(0, result.returncode)
            self.assertIn(path, result.stderr)

    def test_what_main_gained_since_the_branch_started_is_left_out(self):
        self.git("checkout", "-q", "main")
        self.write("src/Order/Domain/Order.php", "main\n")
        self.commit()
        self.git("checkout", "-q", "feature")
        self.assertEqual("", self.changed().stdout)

    def test_a_base_that_cannot_be_read_fails(self):
        for base in ("nowhere", ""):
            result = self.changed(base)
            self.assertNotEqual(0, result.returncode)
            self.assertIn("cannot be read", result.stderr)

    def test_a_checkout_too_shallow_to_hold_its_base_fails(self):
        self.commit()
        with tempfile.TemporaryDirectory() as directory:
            self.git("clone", "-q", "--depth=1", "--branch=feature", self.root.as_uri(), "checkout", root=directory)
            result = self.changed("HEAD^1", root=Path(directory) / "checkout")
        self.assertNotEqual(0, result.returncode)
        self.assertIn("cannot be read", result.stderr)

    def test_a_new_file_git_does_not_follow_fails(self):
        self.write("src/Order/Domain/Order.php", "new\n")
        result = self.changed()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("src/Order/Domain/Order.php", result.stderr)


if __name__ == "__main__":
    unittest.main()
