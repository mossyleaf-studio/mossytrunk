#!/usr/bin/env python3
import fnmatch
import importlib.util
import json
import os
import re
import subprocess
import sys
import tomllib

STYLED = (".css", ".scss", ".vue", ".svelte")
MARKUP = (".vue", ".svelte", ".twig", ".html")
SCRIPTS = (".js", ".mjs", ".ts", ".vue", ".svelte")
COMMENT = {
    ".js": r"\s*(//|/\*)",
    ".mjs": r"\s*(//|/\*)",
    ".ts": r"\s*(//|/\*)",
    ".css": r"\s*/\*",
    ".vue": r"\s*(//|/\*|<!--)",
    ".svelte": r"\s*(//|/\*|<!--)",
    ".php": r"\s*//",
    ".rs": r"\s*(//|/\*)",
}
SUITE = re.compile(
    r"\bci-checks\b|\bci-e2e\b|make (qa|test|gate)\b|qa\.sh|nextest run|cargo test(?!.*--no-run)|\bvitest\b"
    r"|playwright test|\bphpunit\b|uses: \./\.github/workflows/"
)
HEX = re.compile(r"(^\s*[\w-]+\(|:\s)[^;{}]*(?<!url\()#([0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})(?=[\s;,)]|$)")
BUILD_FILES = ("Makefile", "common.mk", "android.mk")
SYNCED = BUILD_FILES + (
    "cliff.toml", "bin/ci_plan.py", "bin/crap", "bin/rules.py", "e2e/tests/support/layout.js", "e2e/tests/support/measure.js",
    "e2e/tests/support/focus.js", "e2e/tests/support/focus-watch.js", "deptrac.yaml", "phpunit.dist.xml",
    ".github/workflows/pr.yml", ".github/workflows/main.yml", ".github/workflows/release.yml", ".github/workflows/audit.yml",
    ".github/actions/dev-stack/action.yml", ".github/actions/docker-hub/action.yml", ".github/actions/prod-image/action.yml",
)
REMOVED = (".github/workflows/ci.yml",)
TEST_FILE = re.compile(r"\.(test|spec)\.|(^|/)tests?/|/mock")


def matches(path, globs):
    return any(fnmatch.fnmatch(path, glob) for glob in globs)


def is_test(path):
    return bool(TEST_FILE.search(path))


def ext(path):
    return os.path.splitext(path)[1]


def production_lines(path, text):
    for number, line in enumerate(text.split("\n"), 1):
        if ext(path) == ".rs" and line.startswith("#[cfg(test)]"):
            return
        yield number, line


def styles(path, text):
    inside = path.endswith((".css", ".scss"))
    for number, line in enumerate(text.split("\n"), 1):
        if not inside and re.match(r"\s*<style\b", line):
            inside = True
            line = line.split(">", 1)[-1]
        yield number, line if inside else ""
        if inside and "</style>" in line:
            inside = False


def rule_layers(path, text, config):
    if not path.endswith(STYLED):
        return
    for number, line in enumerate(text.split("\n"), 1):
        if re.search(r"(?<![\w-])z-index:\s*\d{2,}", line):
            yield number, "use a named layer, var(--z-...), not a z-index number"


def rule_colours(path, text, config):
    if not path.endswith(STYLED) or is_test(path):
        return
    for number, line in styles(path, text):
        if HEX.search(re.sub(r"--[\w-]+:[^;]*;?|/\*.*?(\*/|$)", "", line)):
            yield number, "take the colour from a token, var(--...), not a hex value"


def rule_icons(path, text, config):
    if not path.endswith(MARKUP) or is_test(path):
        return
    for number, line in enumerate(text.split("\n"), 1):
        if re.search(r"<svg[\s>]", line):
            yield number, "use an icon of the library, not a drawn svg"


def rule_search(path, text, config):
    if not path.endswith(SCRIPTS) or is_test(path):
        return
    for match in re.finditer(r"toLowerCase\(\)\s*\.(includes|indexOf|startsWith)\(", text):
        yield text.count("\n", 0, match.start()) + 1, "this search misses accents: fold both sides first"


def rule_rows(path, text, config):
    if not path.endswith((".vue", ".svelte")) or is_test(path):
        return
    for tag in re.finditer(r"<(?:button|a|h[1-6]|span|strong|p|div)\b(?:[^>\"]|\"[^\"]*\")*>", text):
        name = re.search(r'(?<![:\w-])class="(?:[^"]*[\s_-])?((?:[\w-]+__)?(?:title|name))(?=[\s"])[^"]*"', tag.group(0))
        if not name or not re.search(r"(@click|onclick)\b", tag.group(0)):
            continue
        if re.search(r"(title|name)::after\s*\{[^}]*inset:\s*0", text):
            continue
        yield text.count("\n", 0, tag.start()) + 1, "make the whole row clickable, not only its title"


def rule_native_controls(path, text, config):
    if not path.endswith(".vue"):
        return
    for match in re.finditer(r"<select\b|<input\b[^>]*\btype\s*=\s*[\"']?(checkbox|radio|date|number)\b", text, re.I):
        yield text.count("\n", 0, match.start()) + 1, "use a Reka-based Base component, not a native select or specialized input"


def rule_phpstan_suppression(path, text, config):
    if not path.endswith(".php"):
        return
    for match in re.finditer(r"@?phpstan-ignore", text):
        yield text.count("\n", 0, match.start()) + 1, "fix the type error, or list the ignore in phpstan.dist.neon, never inline"


def rule_json_decode(path, text, config):
    if not path.endswith(".php") or not path.startswith("src/") or path.startswith(("src/Infrastructure/", "src/Presentation/")):
        return
    for match in re.finditer(r"\bjson_decode\s*\(", text):
        yield text.count("\n", 0, match.start()) + 1, "decode JSON in Infrastructure or Presentation, not in Domain or Application"


PER_FILE = {
    "native-controls": rule_native_controls,
    "phpstan-suppression": rule_phpstan_suppression,
    "json-decode": rule_json_decode,
    "layers": rule_layers,
    "colours": rule_colours,
    "icons": rule_icons,
    "search": rule_search,
    "rows": rule_rows,
}


def rule_banned(files, config):
    for ban in config.get("banned", []):
        for path, text in files:
            if not matches(path, ban["in"]) or matches(path, config.get("allow", {}).get("banned", [])) or is_test(path):
                continue
            for number, line in production_lines(path, text):
                if ext(path) in COMMENT and re.match(COMMENT[ext(path)], line):
                    continue
                if re.search(ban["pattern"], line, re.I):
                    yield path, number, ban["why"]


def rule_comments(files, config):
    allowed = config.get("comments", {})
    counts = {}
    for path, text in files:
        kind = ext(path)
        if kind in allowed:
            counts[kind] = counts.get(kind, 0) + sum(bool(re.match(COMMENT[kind], line)) for line in text.split("\n"))
    for kind, limit in allowed.items():
        if counts.get(kind, 0) > limit:
            yield "rules.json", 1, "%d comment lines in %s files, %d allowed: delete the new ones" % (
                counts[kind], kind, limit
            )


def jobs_of(text):
    body = re.split(r"^jobs:\s*$", text, maxsplit=1, flags=re.M)
    if len(body) < 2:
        return
    start = text.index(body[1])
    heads = list(re.finditer(r"^  ([\w-]+):\s*$", body[1], re.M))
    for head, following in zip(heads, heads[1:] + [None]):
        block = body[1][head.end():following.start() if following else None]
        yield head.group(1), text.count("\n", 0, start + head.start()) + 1, block


def rule_ci(root):
    folder = os.path.join(root, ".github/workflows")
    for name in sorted(os.listdir(folder)) if os.path.isdir(folder) else []:
        if not name.endswith((".yml", ".yaml")):
            continue
        path = os.path.join(".github/workflows", name)
        text = open(os.path.join(root, path), encoding="utf-8").read()
        triggers = re.split(r"^jobs:", text, maxsplit=1, flags=re.M)[0]
        pushed = re.search(r"^  push:|^on:\s*(push|\[[^\]]*push)", triggers, re.M)
        for job, number, block in jobs_of(text):
            steps = "\n".join(line for line in block.split("\n") if not line.lstrip().startswith("#"))
            runs_suite = SUITE.search(steps)
            guard = re.search(r"^    if:(.*)$", block, re.M)
            guarded = guard and re.search(r"== 'pull_request'|!= 'push'", guard.group(1))
            if pushed and runs_suite and not guarded:
                yield path, number, "job %s tests again after the merge: guard it with `if: github.event_name != 'push'`" % job
            if runs_suite and not re.search(r"^    timeout-minutes:", block, re.M) and "uses: ./" not in runs_suite.group(0):
                yield path, number, "job %s has no timeout-minutes: give it a time limit" % job


def rule_map(root, files, config):
    if "map" not in config:
        return
    text = open(os.path.join(root, config["map"]["file"]), encoding="utf-8").read()
    for path, _ in files:
        if fnmatch.fnmatch(path, config["map"]["in"]) and ".test." not in path and os.path.basename(path) not in text:
            yield config["map"]["file"], 1, "%s is missing from the map" % path


def keys_of(value, prefix=""):
    if not isinstance(value, dict):
        return {prefix}
    return set().union(set(), *(keys_of(child, prefix + "." + name if prefix else name) for name, child in value.items()))


def rule_translations(root):
    base = "assets/vue/i18n"
    languages = sorted(name for name in os.listdir(os.path.join(root, base)) if os.path.isdir(os.path.join(root, base, name))) if os.path.isdir(os.path.join(root, base)) else []
    namespaces = sorted({name for language in languages for name in os.listdir(os.path.join(root, base, language)) if name.endswith(".json")})
    for namespace in namespaces:
        keys = {}
        for language in languages:
            path = os.path.join(base, language, namespace)
            if os.path.isfile(os.path.join(root, path)):
                with open(os.path.join(root, path), encoding="utf-8") as handle:
                    keys[language] = keys_of(json.load(handle))
            else:
                yield path, 1, "%s is missing in %s" % (namespace, language)
        every = set().union(*keys.values()) if keys else set()
        for language, present in keys.items():
            for key in sorted(every - present):
                yield os.path.join(base, language, namespace), 1, "%s is missing in %s" % (key, language)


def rule_file_limits(root, config):
    for path, limit in config.get("fileLimits", {}).items():
        if os.path.isfile(os.path.join(root, path)):
            with open(os.path.join(root, path), encoding="utf-8") as handle:
                lines = len(handle.read().splitlines())
            if lines > limit:
                yield path, 1, "%d lines, the ratchet allows %d: split it, never raise the limit" % (lines, limit)


def rule_crates(root, files):
    manifests = subprocess.run(
        ["git", "ls-files", "-co", "--exclude-standard", "--", "Cargo.toml", "*/Cargo.toml"],
        cwd=root, check=True, capture_output=True, text=True,
    ).stdout.split()
    for manifest in manifests:
        folder = os.path.dirname(manifest)
        with open(os.path.join(root, manifest), encoding="utf-8") as handle:
            crate = tomllib.loads(handle.read())
        tables = [crate] + list(crate.get("target", {}).values())
        source = "\n".join(text for path, text in files if path.startswith(folder + "/") and path.endswith(".rs"))
        if folder.endswith("workspace-hack") or not source:
            continue
        for table in tables:
            for kind in ("dependencies", "dev-dependencies", "build-dependencies"):
                for name, spec in table.get(kind, {}).items():
                    if name.endswith("workspace-hack") or isinstance(spec, dict) and spec.get("optional"):
                        continue
                    if not re.search(r"\b%s\b" % name.replace("-", "_"), source):
                        yield manifest, 1, "%s is never used: delete the dependency" % name


def read_text(root, path):
    with open(os.path.join(root, path), encoding="utf-8") as handle:
        return handle.read()


PHP_TYPE = re.compile(r"^[ \t]*(?:(?:final|abstract|readonly)\s+)*(class|interface|trait|enum)\s+(\w+)([^{;]*)\{", re.M)
PHP_IMPORT = re.compile(r"^use\s+([\w\\]+)(?:\s+as\s+(\w+))?\s*;", re.M)
PHP_TRAIT_USE = re.compile(r"^[ \t]+use\s+([\w\\]+(?:\s*,\s*[\w\\]+)*)\s*[;{]", re.M)
PHP_PARENTS = re.compile(r"\b(?:extends|implements)\s+([\w\\]+(?:\s*,\s*[\w\\]+)*)")
PHP_METHODS = re.compile(r"\bfunction\s+&?\s*(\w+)\s*\(")
PHP_CONSTANTS = re.compile(r"\bconst\s+(?:[?\w\\|&()]+\s+)?(\w+)\s*=")
PHP_CASES = re.compile(r"^[ \t]*case\s+(\w+)\s*(?:=[^;:]*)?;", re.M)
PHP_PROPERTIES = re.compile(
    r"\b(?:(?:public|protected|private|readonly|static|final|abstract)(?:\(set\))?\s+)+(?:[?\w\\|&()]+\s+)?(\$\w+)"
)
DOC_MEMBER = re.compile(r"(?<![\w$])([A-Za-z_]\w*)::(\$?[A-Za-z_]\w*)(?![\w*])")
DOC_TEST_FILE = re.compile(r"(?<![\w.*…/-])(?:[\w.*…-]+/)*(?:[\w*][\w.*-]*\.(?:spec|test)\.[jt]s|[A-Z*][\w*]*Test(?:\.php)?)(?![\w-])")


def php_classes(sources):
    classes = {}
    for _, text in sources:
        imports = {alias or name.rsplit("\\", 1)[-1]: name for name, alias in PHP_IMPORT.findall(text)}
        found = list(PHP_TYPE.finditer(text))
        for match, following in zip(found, found[1:] + [None]):
            kind, name, header = match.groups()
            body = text[match.end():following.start() if following else len(text)]
            members = {member for pattern in (PHP_METHODS, PHP_CONSTANTS, PHP_CASES, PHP_PROPERTIES) for member in pattern.findall(body)}
            if kind == "enum":
                members |= {"cases", "from", "tryFrom"}
            written = PHP_PARENTS.findall(header) + PHP_TRAIT_USE.findall(body)
            parents = [imports.get(parent.strip(), parent.strip()) for group in written for parent in group.split(",")]
            classes.setdefault(name, []).append((members, parents))
    return classes


def has_member(classes, name, member, seen):
    seen.add(name)
    inherited = False
    for members, parents in classes[name]:
        if member in members:
            return True
        for parent in parents:
            namespace, separator, short = parent.rpartition("\\")
            if short not in classes or (separator and not namespace.lstrip("\\").startswith("App")):
                inherited = None
            elif short not in seen:
                found = has_member(classes, short, member, seen)
                if found:
                    return True
                if found is None:
                    inherited = None
    return inherited


def files_under(root, folder, suffixes):
    for parent, folders, names in os.walk(os.path.join(root, folder)):
        folders[:] = sorted(name for name in folders if name != "node_modules")
        for name in sorted(names):
            if name.endswith(suffixes):
                yield os.path.relpath(os.path.join(parent, name), root).replace(os.sep, "/")


def test_file_exists(written, paths, classes):
    pattern = written.replace("…", "*")
    if pattern.endswith("Test"):
        if "/" not in pattern and pattern in classes:
            return True
        pattern += ".php"
    if "/" not in pattern:
        paths = [path.rsplit("/", 1)[-1] for path in paths]
    return any(fnmatch.fnmatchcase(path, pattern) for path in paths)


def rule_docs_references(root, files, config):
    sources = [(path, text) for path, text in files if path.startswith(("src/", "tests/")) and path.endswith(".php")]
    sources += [(path, read_text(root, path)) for path in files_under(root, "fixtures", (".php",))]
    classes = php_classes(sources)
    in_src = php_classes([source for source in sources if source[0].startswith("src/")])
    tests = [path for path, _ in sources if path.startswith("tests/")]
    specs = [path for folder in ("e2e", "assets") for path in files_under(root, folder, (".js", ".ts"))]
    for page in files_under(root, "docs", (".md",)):
        for number, line in enumerate(read_text(root, page).split("\n"), 1):
            for match in DOC_MEMBER.finditer(line):
                name, member = match.groups()
                if name not in classes or member == "class" or has_member(classes, name, member, set()) is not False:
                    continue
                owners = sorted(owner for owner, found in in_src.items() if any(member in members for members, _ in found))
                elsewhere = ": %s is declared by %s" % (member, ", ".join(owners)) if owners else ""
                yield page, number, "`%s`: %s has no such member%s" % (match.group(0), name, elsewhere)
            for match in DOC_TEST_FILE.finditer(line):
                written = match.group(0)
                if not test_file_exists(written, tests if written.endswith(("Test", ".php")) else specs, classes):
                    yield page, number, "`%s`: no such test file" % written


def rule_stale_allow(files, config, rules):
    for name, globs in config.get("allow", {}).items():
        if name not in rules:
            continue
        for glob in globs:
            covered = ((path, text) for path, text in files if fnmatch.fnmatch(path, glob))
            if not any(True for path, text in covered for _ in rules[name](path, text, config)):
                yield "rules.json", 1, "%s no longer needs its exception to %s: remove it" % (glob, name)


def changed_files(root):
    base = subprocess.run(
        ["git", "merge-base", os.environ.get("RULES_BASE", "origin/main"), "HEAD"],
        cwd=root, capture_output=True, text=True,
    )
    if base.returncode:
        return []
    git = lambda *args: subprocess.run(["git", *args], cwd=root, check=True, capture_output=True, text=True).stdout.split()
    changed = git("diff", "--name-only", base.stdout.strip()) + git("ls-files", "-o", "--exclude-standard")
    return [path for path in changed if "__pycache__/" not in path]


def rule_build(root):
    changed = changed_files(root)
    build = [path for path in changed if path in BUILD_FILES]
    synced = lambda path: path in SYNCED or path in REMOVED and not os.path.exists(os.path.join(root, path))
    if build and not all(synced(path) for path in changed):
        for path in build:
            yield path, 1, "change Makefile and common.mk in a pull request of their own, with no other file"


def local_rules(root):
    path = os.path.join(root, "bin", "rules_local.py")
    if not os.path.isfile(path):
        return {}, {}
    spec = importlib.util.spec_from_file_location("rules_local", path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return getattr(module, "PER_FILE", {}), getattr(module, "PER_REPO", {})


def check(root):
    with open(os.path.join(root, "rules.json"), encoding="utf-8") as handle:
        config = json.load(handle)
    listed = subprocess.run(
        ["git", "ls-files", "-co", "--exclude-standard", "--"] + config["roots"],
        cwd=root, check=True, capture_output=True, text=True,
    ).stdout.split("\n")
    files = []
    for path in listed:
        if ext(path) in set(STYLED + MARKUP + SCRIPTS) | set(COMMENT) and os.path.isfile(os.path.join(root, path)):
            if not matches(path, config.get("ignore", [])):
                files.append((path, open(os.path.join(root, path), encoding="utf-8").read()))
    found = []
    local_per_file, local_per_repo = local_rules(root)
    per_file = {**PER_FILE, **local_per_file}
    for rule, scan in per_file.items():
        allowed = config.get("allow", {}).get(rule, [])
        for path, text in files:
            if not matches(path, allowed):
                found += [(path, number, rule, why) for number, why in scan(path, text, config)]
    found += [(path, number, "banned", why) for path, number, why in rule_banned(files, config)]
    found += [(path, number, "comments", why) for path, number, why in rule_comments(files, config)]
    found += [(path, number, "ci", why) for path, number, why in rule_ci(root)]
    found += [(path, number, "crates", why) for path, number, why in rule_crates(root, files)]
    found += [(path, number, "map", why) for path, number, why in rule_map(root, files, config)]
    found += [(path, number, "translations", why) for path, number, why in rule_translations(root)]
    found += [(path, number, "file-limit", why) for path, number, why in rule_file_limits(root, config)]
    found += [(path, number, "build", why) for path, number, why in rule_build(root)]
    found += [(path, number, "docs-references", why) for path, number, why in rule_docs_references(root, files, config)]
    found += [(path, number, "stale-exception", why) for path, number, why in rule_stale_allow(files, config, per_file)]
    for rule, scan in local_per_repo.items():
        found += [(path, number, rule, why) for path, number, why in scan(root, files, config)]
    return found


if __name__ == "__main__":
    problems = check(sys.argv[1] if len(sys.argv) > 1 else ".")
    for path, number, rule, why in problems:
        print("%s:%d: [%s] %s" % (path, number, rule, why))
    print("rules: %s" % ("%d problems" % len(problems) if problems else "ok"))
    sys.exit(1 if problems else 0)
