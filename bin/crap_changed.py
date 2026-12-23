#!/usr/bin/env python3
import subprocess
import sys

import check


def problems(output, sources):
    names = [" %s:" % check.php_name(path) for path in sources]
    return [line for line in output.splitlines() if any(name in line for name in names)]


def main(*sources):
    result = subprocess.run([*check.PHP, "php", "bin/crap", "var/coverage/crap4j.xml"], capture_output=True, text=True)
    if result.returncode not in (0, 1):
        print(result.stdout + result.stderr)
        return 2
    found = problems(result.stdout, sources)
    print("\n".join(found) or "The %d changed files are within the CRAP limits." % len(sources))
    return 1 if found else 0


if __name__ == "__main__":
    sys.exit(main(*sys.argv[1:]))
