import os
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

VERIFY = Path(__file__).parents[1] / ".claude/skills/verify-mossytrunk/verify"
DOCKER = """#!/usr/bin/env python3
import json, os, sys
with open(os.environ["CALLS"], "a") as calls:
    calls.write(" ".join(sys.argv[1:]) + "\\n")
if sys.argv[1] == "ps":
    of_code = any(argument.startswith("label=com.docker.compose.service=") for argument in sys.argv)
    print(os.environ.get("CODE_OWNER" if of_code else "OWNER", ""))
if sys.argv[1:3] == ["compose", "port"]:
    print(os.environ.get("PUBLISHED_" + sys.argv[3].upper().replace("-", "_"), ""))
if sys.argv[1:3] == ["compose", "config"]:
    ports = [os.environ[name] for name in ("HTTP_PORT", "DEV_SERVER_PORT", "OIDC_PORT", "POSTGRES_PORT")]
    ports += [os.environ["VERIFY_PORT_%d" % n] for n in range(1, 5) if "VERIFY_PORT_%d" % n in os.environ]
    print(json.dumps({"name": os.environ["COMPOSE_PROJECT_NAME"], "services": {"a": {"ports": [{"published": port} for port in ports]}}}))
"""


class VerifyTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)
        (self.root / "docker").write_text(DOCKER)
        (self.root / "docker").chmod(0o755)

    def verify(self, *args, script=VERIFY, **settings):
        calls = self.root / "calls"
        calls.write_text("")
        env = {name: value for name, value in os.environ.items() if not name.startswith("VERIFY_")}
        env.update({"PATH": "%s:%s" % (self.root, env["PATH"]), "CALLS": str(calls)}, **settings)
        result = subprocess.run([script, *args], env=env, capture_output=True, text=True)
        return result.returncode, result.stderr, calls.read_text()

    def start_services(self, **settings):
        tree = self.root / "tree"
        script = tree / VERIFY.relative_to(VERIFY.parents[3])
        for folder in (script.parent, tree / "vendor", tree / "e2e/node_modules", tree / "public/verify/build", tree / "public/build"):
            folder.mkdir(parents=True, exist_ok=True)
        shutil.copy(VERIFY, script)
        (tree / "public/verify/build/entrypoints.json").touch()
        (tree / "public/build/entrypoints.json").touch()
        (self.root / "curl").write_text("#!/bin/sh\n")
        (self.root / "curl").chmod(0o755)
        code, error, calls = self.verify("start-services", script=script, **settings)
        self.assertEqual((0, ""), (code, error))
        return calls.splitlines()

    def journeys(self, *files, **settings):
        skill = self.root / "skill"
        skill.mkdir(exist_ok=True)
        shutil.copy(VERIFY, skill / "under-test")
        (skill / "verify").write_text('#!/bin/sh\necho "$@" >> "$CALLS"\n[ "$2" != stops.mjs ] || touch "$GATE_STOP"\n[ "$2" != fails.mjs ]\n')
        (skill / "verify").chmod(0o755)
        calls = self.root / "calls"
        calls.write_text("")
        env = {**os.environ, "CALLS": str(calls), "VERIFY_JOURNEYS": "1", "GATE_STOP": str(self.root / "stop"), **settings}
        result = subprocess.run([skill / "under-test", "journeys", *files], env=env, capture_output=True, text=True)
        return result.returncode, calls.read_text().splitlines(), result.stdout

    def test_each_journey_is_replayed_on_fresh_fixtures_and_the_stack_taken_down(self):
        code, calls, _ = self.journeys("a.mjs", "b.mjs")
        self.assertEqual((0, ["up", "reset", "run a.mjs", "reset", "run b.mjs", "down"]), (code, calls))

    def test_a_failed_journey_is_named_and_the_others_still_run(self):
        code, calls, output = self.journeys("fails.mjs", "b.mjs")
        self.assertEqual((1, ["up", "reset", "run fails.mjs", "reset", "run b.mjs", "down"]), (code, calls))
        self.assertIn("FAIL journey fails", output)

    def test_the_journeys_left_once_a_step_failed_are_stopped_not_passed(self):
        code, calls, output = self.journeys("stops.mjs", "b.mjs")
        self.assertEqual((3, ["up", "reset", "run stops.mjs", "down"]), (code, calls))
        self.assertIn("journeys not replayed: b.mjs", output)
        self.assertEqual((3, []), self.journeys("b.mjs")[:2])

    def test_a_ticket_container_published_on_another_port_is_removed_before_the_start(self):
        calls = self.start_services(VERIFY_TICKET="7", PUBLISHED_OIDC="0.0.0.0:8092", PUBLISHED_DATABASE="0.0.0.0:5433")
        start = calls.index("compose up -d --wait --no-recreate database oidc gotenberg")
        for service in ("oidc", "database"):
            self.assertIn("compose rm -sf " + service, calls[:start])

    def test_ticket_containers_on_the_ticket_ports_are_left_running(self):
        calls = self.start_services(VERIFY_TICKET="7", PUBLISHED_OIDC="0.0.0.0:10072", PUBLISHED_DATABASE="0.0.0.0:10073")
        self.assertNotIn("compose rm -sf oidc", calls)
        self.assertNotIn("compose rm -sf database", calls)

    def test_without_a_ticket_the_shared_oidc_and_database_are_not_checked(self):
        calls = self.start_services()
        self.assertNotIn("compose rm -sf oidc", calls)
        self.assertNotIn("compose rm -sf database", calls)

    def test_without_a_ticket_the_settings_the_gate_exports_are_ignored(self):
        code, error, calls = self.verify("sql", "select 1", COMPOSE_PROJECT_NAME="ticket-9-qa", HTTP_PORT="0", POSTGRES_PORT="0")
        self.assertEqual((0, ""), (code, error))
        self.assertIn("compose exec -T database psql -U app -d app -At -c select 1", calls)

    def test_each_reviewer_of_a_ticket_reads_its_own_database_of_the_ticket_stack(self):
        code, error, calls = self.verify("sql", "select 1", VERIFY_TICKET="1099", VERIFY_REVIEWER="4")
        self.assertEqual((0, ""), (code, error))
        self.assertIn("label=com.docker.compose.project=mossytrunk-ticket-1099", calls)
        self.assertIn("-d app_verify4 ", calls)

    def test_wrong_settings_are_refused_before_docker_is_called(self):
        for settings in ({"VERIFY_TICKET": "0"}, {"VERIFY_TICKET": "1100"}, {"VERIFY_TICKET": "abc"}, {"VERIFY_TICKET": "7", "VERIFY_REVIEWER": "5"}, {"VERIFY_REVIEWER": "2"}):
            for command in ("up", "doctor", "reset", "sql", "down"):
                with self.subTest(command=command, **settings):
                    code, error, calls = self.verify(command, **settings)
                    self.assertEqual((1, ""), (code, calls))
                    self.assertIn("from 1 to 1099", error)

    def test_the_ports_of_louis_stack_are_refused(self):
        for port in ("8080", "8081", "8092", "5433"):
            code, error, calls = self.verify("sql", "select 1", VERIFY_HTTP_PORT=port)
            self.assertEqual(1, code)
            self.assertIn("ports outside the verify block", error)
            self.assertNotIn("psql", calls)

    def test_a_ticket_stack_of_another_worktree_is_refused_with_both_folders(self):
        code, error, calls = self.verify("sql", "select 1", VERIFY_TICKET="7", OWNER=str(self.root))
        self.assertEqual(1, code)
        self.assertIn("runs from %s, not from your worktree %s" % (self.root, VERIFY.parents[3]), error)
        self.assertNotIn("psql", calls)

    def test_up_on_a_ticket_stack_of_another_worktree_removes_nothing(self):
        code, _, calls = self.verify("up", VERIFY_TICKET="7", OWNER=str(self.root))
        self.assertEqual(1, code)
        self.assertNotIn(" rm ", calls)

    def test_without_a_ticket_a_shared_stack_serving_another_worktree_is_refused_with_both_folders(self):
        for command in ("run", "reset", "sql", "doctor", "down"):
            with self.subTest(command=command):
                code, error, calls = self.verify(command, CODE_OWNER=str(self.root))
                self.assertEqual(1, code)
                self.assertIn("runs from %s, not from your worktree %s" % (self.root, VERIFY.parents[3]), error)
                self.assertNotIn(" exec ", calls)
                self.assertNotIn(" down ", calls)

    def test_a_database_container_kept_from_another_worktree_does_not_block_the_one_serving_yours(self):
        code, error, _ = self.verify("sql", "select 1", OWNER=str(self.root), CODE_OWNER=str(VERIFY.parents[3]))
        self.assertEqual((0, ""), (code, error))
