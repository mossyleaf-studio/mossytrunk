#!/usr/bin/env python3
import subprocess
import sys

import check


def problems(output, sources):
    classes = ["App\\" + path[len("src/"):-len(".php")].replace("/", "\\") for path in sources]
    names = [" %s%s" % (name, end) for name in classes for end in (":", " is gone:")]
    return [line for line in output.splitlines() if any(name in line for name in names)]


def main(*sources):
    result = subprocess.run([*check.PHP, "php", "bin/crap", "var/coverage/crap4j.xml"], capture_output=True, text=True)
    if result.returncode != 0 and not (result.returncode == 1 and "method(s) above CRAP" in result.stderr):
        print(result.stdout + result.stderr + "bin/crap did not run: nothing was checked.")
        return 2
    found = problems(result.stdout, sources)
    print("\n".join(found) or "The %d changed files are within the CRAP limits." % len(sources))
    return 1 if found else 0


if __name__ == "__main__":
    sys.exit(main(*sys.argv[1:]))
