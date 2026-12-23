#!/usr/bin/env python3
import sys
from concurrent.futures import ThreadPoolExecutor

import check

JOURNEYS = ".claude/skills/verify-mossytrunk/steps/"
INVARIANTS = (
    "src/Stock/Domain/",
    "src/Stock/Application/",
    "src/Order/Domain/",
    "src/Order/Application/",
    "src/Purchasing/Domain/",
    "src/Purchasing/Application/",
    "src/Discount/Domain/",
    "src/Product/Application/MoveVariant/",
    "src/Integration/Application/ImportSales/",
    "src/Shared/Infrastructure/Persistence/Doctrine/",
    "migrations/",
)


def steps(changed, checks):
    goals = {name: [name] for name in ("rules", *checks)}
    goals["crap"] = ["crap", "mutation-changed"]
    specs = [path[len("e2e/"):] for path in changed if path.startswith("e2e/tests/") and path.endswith(".spec.js")]
    if specs:
        goals["e2e"] = ["e2e", "PLAYWRIGHT_ARGS=" + " ".join(specs)]
    journeys = [path for path in changed if path.startswith(JOURNEYS)]
    if journeys:
        goals["journeys"] = ["journeys", "JOURNEYS=" + " ".join(journeys)]
    if any(path.startswith(INVARIANTS) for path in changed):
        goals["invariants"] = ["invariants"]
    return [(name, ["make", *goal]) for name, goal in goals.items()]


def main(base, *checks):
    planned = steps(check.changed_files(".", base), checks)
    with ThreadPoolExecutor() as pool:
        passed = list(pool.map(check.run, planned))
    failed = [name for (name, _), ok in zip(planned, passed) if not ok]
    print("make gate: " + ("FAILED (%s)" % ", ".join(failed) if failed else "ok"))
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main(*sys.argv[1:]))
