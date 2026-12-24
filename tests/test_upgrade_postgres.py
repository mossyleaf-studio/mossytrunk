import os
import subprocess
import tempfile
import unittest
from pathlib import Path

SCRIPT = Path(__file__).parents[1] / "deploy" / "upgrade-postgres.sh"

DOCKER = """#!/bin/sh
echo "$*" >> calls
case "$*" in
    *"$BREAK"*) exit 1 ;;
    *server_version_num*) echo 180001 ;;
    *table_schema*)
        case "$*" in
            *.env.upgrade*) echo "public.orders ${ROWS_19:-3}" ;;
            *) echo "public.orders 3" ;;
        esac ;;
    *config*) echo "name: stub" ;;
    *pg_restore*) cat > /dev/null ;;
esac
"""


class UpgradePostgresTest(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.folder = Path(folder.name)
        (self.folder / "compose.yaml").write_text("image: postgres:${POSTGRES_MAJOR:-18}-alpine\n")
        (self.folder / ".env").write_text("TAG=latest\n")
        docker = self.folder / "docker"
        docker.write_text(DOCKER)
        docker.chmod(0o755)

    def run_script(self, action, **env):
        env = {**os.environ, "REMOTE_DOCKER": "./docker", "BREAK": "nothing breaks", **env}
        return subprocess.run(["sh", str(SCRIPT), action, "--here"], cwd=self.folder, env=env, capture_output=True, text=True, timeout=60)

    def env_file(self):
        return (self.folder / ".env").read_text()

    def calls(self):
        return (self.folder / "calls").read_text().splitlines()

    def test_upgrade_switches_to_19_once_the_row_counts_match(self):
        result = self.run_script("upgrade")
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual("TAG=latest\nPOSTGRES_MAJOR=19\n", self.env_file())
        self.assertIn("public.orders 3", result.stdout)

    def test_a_failed_step_starts_18_again(self):
        for step in ("pg_dump", "pg_restore", "touch", "up -d --wait database"):
            with self.subTest(step=step):
                result = self.run_script("upgrade", BREAK=step)
                self.assertNotEqual(0, result.returncode)
                self.assertEqual("TAG=latest\n", self.env_file())
                self.assertEqual("compose up -d --wait", self.calls()[-1])

    def test_different_row_counts_start_18_again(self):
        result = self.run_script("upgrade", ROWS_19="2")
        self.assertNotEqual(0, result.returncode)
        self.assertIn("row counts differ", result.stderr)
        self.assertEqual("TAG=latest\n", self.env_file())

    def test_upgrade_refuses_a_server_already_on_19(self):
        (self.folder / ".env").write_text("POSTGRES_MAJOR=19\n")
        self.assertNotEqual(0, self.run_script("upgrade").returncode)
        self.assertFalse((self.folder / "calls").exists())

    def test_rollback_goes_back_to_18(self):
        (self.folder / ".env").write_text("TAG=latest\nPOSTGRES_MAJOR=19\n")
        result = self.run_script("rollback")
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual("TAG=latest\n", self.env_file())

    def test_a_failed_dump_leaves_no_partial_file(self):
        result = self.run_script("upgrade", BREAK="pg_dump")
        self.assertNotEqual(0, result.returncode)
        self.assertEqual([], list(self.folder.glob("*.dump")))

    def test_an_unwritable_env_next_keeps_env(self):
        (self.folder / ".env.next").mkdir()
        for action, content in (("upgrade", "TAG=latest\n"), ("rollback", "TAG=latest\nPOSTGRES_MAJOR=19\n")):
            with self.subTest(action=action):
                (self.folder / ".env").write_text(content)
                self.assertNotEqual(0, self.run_script(action).returncode)
                self.assertEqual(content, self.env_file())

    def test_rollback_says_when_19_could_not_be_dumped(self):
        (self.folder / ".env").write_text("TAG=latest\nPOSTGRES_MAJOR=19\n")
        result = self.run_script("rollback", BREAK="pg_dump")
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertIn("could not be dumped: it is only in the database_data_19 volume", result.stdout)
        self.assertEqual([], list(self.folder.glob("*.dump")))

    def test_rollback_without_18_data_stays_on_19(self):
        (self.folder / ".env").write_text("POSTGRES_MAJOR=19\n")
        result = self.run_script("rollback", BREAK="PG_VERSION")
        self.assertNotEqual(0, result.returncode)
        self.assertEqual("POSTGRES_MAJOR=19\n", self.env_file())


if __name__ == "__main__":
    unittest.main()
