import itertools
import json
import os
import re
import subprocess

MESSAGES = ("assets/vue/i18n/fr", "translations")
MENTIONING = (".claude/skills/verify-mossytrunk", "e2e/tests")
PARAM = re.compile(r"\{\{ *\w+ *\}\}|\{\w+(?:,[^{}]*)?\}|%\w+%")
ICU_CHOICE = re.compile(r"\{\s*(\w+)\s*,\s*(?:select|plural|selectordinal)\s*,")
ICU_CASE = re.compile(r"\s*=?\w+\s*\{")
YAML_ENTRY = re.compile(r"^( *)([\w.-]+):(.*)$")
STRINGS = (
    re.compile(r'"((?:\\.|[^"\\\n])*)"'),
    re.compile(r"`((?:\\.|[^`\\\n])*)`"),
    re.compile(r"(?<!\w)'((?:\\.|[^'\\\n]|(?<=\w)'(?=\w))*)'(?!\w)"),
)
REGEX = re.compile(r"""(?:^|(?<=[\s(:,\[=!&|?{`'"]))/((?![ /*])(?:\\.|\[(?:\\.|[^\]\\\n])*\]|[^/\\\n\[])+)/([a-z]*)""")
LETTERS = re.compile(r"[^\W\d_]{2}")


def normalise(text):
    return re.sub(r"\s+", " ", text.replace("’", "'")).strip()


def block_end(text, start):
    depth = 1
    for position in range(start, len(text)):
        depth += {"{": 1, "}": -1}.get(text[position], 0)
        if not depth:
            return position
    return len(text)


def icu_variants(text):
    choice = ICU_CHOICE.search(text)
    if not choice:
        return [text]
    end = block_end(text, choice.end())
    cases, position = [], choice.end()
    while (case := ICU_CASE.match(text, position)) and case.end() <= end:
        close = block_end(text, case.end())
        cases.append(text[case.end():close].replace("#", "{%s}" % choice.group(1)))
        position = close + 1
    return [
        text[:choice.start()] + case + rest
        for case, rest in itertools.product(cases, icu_variants(text[end + 1:]))
    ]


def leaves(value, prefix=""):
    if isinstance(value, dict):
        for name, child in value.items():
            yield from leaves(child, prefix + "." + name if prefix else name)
    elif isinstance(value, str):
        yield prefix, value


def yaml_leaves(text):
    parents = []
    for line in text.split("\n"):
        found = YAML_ENTRY.match(line)
        if not found:
            continue
        indent, value = len(found.group(1)), found.group(3).strip()
        parents = [parent for parent in parents if parent[0] < indent] + [(indent, found.group(2))]
        if value[:1] == "'":
            value = value[1:value.rfind("'")].replace("''", "'")
        elif value[:1] == '"':
            value = value[1:value.rfind('"')].replace('\\"', '"')
        if value:
            yield ".".join(key for _, key in parents), value


def catalogue(sources):
    messages = {}
    for path, text in sources.items():
        if path.startswith(MESSAGES[0] + "/") and path.endswith(".json"):
            for key, value in leaves(json.loads(text)):
                messages[path, key] = (value, [normalise(form) for form in value.split("|")])
        elif path.startswith("translations/") and path.endswith(".fr.yaml"):
            for key, value in yaml_leaves(text):
                messages[path, key] = (value, [normalise(form) for form in icu_variants(value)])
    return messages


def git(root, *args, stdin=None):
    return subprocess.run(["git", *args], cwd=root, input=stdin, capture_output=True)


def base_sources(root):
    base = git(root, "merge-base", os.environ.get("RULES_BASE", "origin/main"), "HEAD")
    if base.returncode:
        return {}
    commit = base.stdout.decode().strip()
    paths = git(root, "ls-tree", "-r", "-z", "--name-only", commit, "--", *MESSAGES).stdout.decode().split("\0")[:-1]
    blobs = git(root, "cat-file", "--batch", stdin="".join("%s:%s\n" % (commit, path) for path in paths).encode()).stdout
    sources, position = {}, 0
    for path in paths:
        start = blobs.index(b"\n", position) + 1
        size = int(blobs[position:start].split()[-1])
        sources[path] = blobs[start:start + size].decode("utf-8")
        position = start + size + 1
    return sources


def tree_texts(root, folders):
    for top in folders:
        for folder, _, names in os.walk(os.path.join(root, top)):
            for name in sorted(names):
                path = os.path.relpath(os.path.join(folder, name), root)
                try:
                    with open(os.path.join(root, path), encoding="utf-8") as handle:
                        yield path, handle.read()
                except UnicodeDecodeError:
                    continue


def guillemets(line):
    opened = []
    for position, character in enumerate(line):
        if character == "«":
            opened.append(position + 1)
        elif character == "»" and opened:
            yield line[opened.pop():position]


def unescape(text):
    text = re.sub(r"\\u([0-9a-fA-F]{4})", lambda found: chr(int(found.group(1), 16)), text)
    return re.sub(r"\\[nt]", " ", text).replace("\\", "")


def quotes(line):
    for pattern in STRINGS:
        for found in pattern.finditer(line):
            yield normalise(unescape(found.group(1)))
    for quoted in guillemets(line):
        yield normalise(quoted)
    for found in REGEX.finditer(line):
        yield normalise(unescape(found.group(1).strip("^$")))


def regexes(line):
    for found in REGEX.finditer(line):
        if LETTERS.search(found.group(1)):
            try:
                yield re.compile(normalise(found.group(1)), re.I if "i" in found.group(2) else 0)
            except re.error:
                continue


def words(text):
    return [word for word in PARAM.sub(" ", text).split() if any(character.isalpha() for character in word)]


class Wordings:
    def __init__(self, forms):
        self.forms = set(forms)
        self.text = "\n".join(self.forms)
        self.masked = PARAM.sub("\0", self.text)
        self.filled = {PARAM.sub("1", form): form for form in self.forms}
        self.templates = [
            (re.compile(".+?".join(map(re.escape, PARAM.split(form.rstrip("."))))), form)
            for form in self.forms
            if PARAM.search(form) and len(words(form)) > 1
        ]

    def holding(self, quote, text):
        found = re.search(r"(?<!\w)%s(?!\w)" % re.escape(quote), text)
        return found and text.split("\n")[text.count("\n", 0, found.start())]

    def filled_in(self, quote):
        rendered = re.sub(r"\$\{[^}]*\}", "1", quote).rstrip(".")
        return next((form for template, form in self.templates if template.fullmatch(rendered)), None)


def quoted_gone(gone, kept, quote):
    if not LETTERS.search(quote):
        return None
    if quote in gone.forms:
        excused = kept.holding(quote, kept.text) or PARAM.search(quote) and kept.filled_in(quote)
        return None if excused else quote
    named = None
    if len(words(quote)) > 1:
        held = gone.holding(quote, gone.masked)
        if held:
            named = gone.text.split("\n")[gone.masked.split("\n").index(held)]
    named = named or gone.filled_in(quote)
    if not named or kept.holding(quote, kept.text) or kept.filled_in(quote):
        return None
    return named


def matched_gone(gone, kept, regex):
    for filled, form in gone.filled.items():
        found = regex.search(filled)
        if found and (len(words(found.group())) > 1 or found.group() == filled):
            still_shown = any(regex.search(text) for texts in (kept.forms, kept.filled) for text in texts)
            return None if still_shown else form
    return None


def rule_gone_labels(root, files, config):
    before = catalogue(base_sources(root))
    if not before:
        return
    after = catalogue(dict(tree_texts(root, MESSAGES)))
    kept = {form for _, forms in after.values() for form in forms}
    keys = {}
    for key, (_, forms) in before.items():
        for form in set(forms) - kept:
            if form not in keys or key in after:
                keys[form] = key
    if not keys:
        return
    gone, kept = Wordings(keys), Wordings(kept)
    for path, text in tree_texts(root, MENTIONING):
        for number, line in enumerate(text.split("\n"), 1):
            if path.endswith((".yaml", ".yml")):
                line = line.replace("''", "\\'")
            named = [quoted_gone(gone, kept, quote) for quote in quotes(line)]
            named += [matched_gone(gone, kept, regex) for regex in regexes(line)]
            for form in sorted(set(filter(None, named))):
                key = keys[form]
                fate = "is now « %s »: quote the new wording or drop the line" % after[key][0] if key in after else "was removed: drop the mention or name what replaced it"
                yield path, number, "« %s » %s" % (form, fate)
