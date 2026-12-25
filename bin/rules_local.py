import fnmatch
import glob
import json
import os
import re

from gone_labels import block_end, leaves, rule_gone_labels

MAX_PARAMS = 7
MAX_PUBLIC_METHODS = 5
MAX_PORT_METHODS = 6
CONNECTORS = "src/Integration/Infrastructure/Connector/"
TESTS = "tests/"
MAX_LINES = {"src/": {".php": 300}, TESTS: {".php": 300, ".py": 300}, "assets/": {".vue": 250, ".js": 150, ".ts": 150}}
HANDLER = ("src/*/Application/*Handler.php", 120)
SCRIPTS = (".js", ".ts", ".vue")
CONTEXTS = (
    "Accounting", "Commission", "Design", "Discount", "Event", "Identity", "Integration", "Order", "Planning",
    "Product", "Purchasing", "Reference", "Reporting", "Sales", "Shared", "Stock",
)
LAYER = re.compile(r"^src/(%s)/(Domain|Application|Infrastructure|Presentation)/" % "|".join(CONTEXTS))
WRITE_CALL = r"^[ \t]*[^\n]*\bawait [^\n]*?\b(?:create|update|delete|order|place|link|save|post|put|patch|del|remove|cancel|archive)\w*\([^\n]*\n"
TOAST_OUTSIDE_MUTATION = r"toast\.success\(|toast\.attempt\((?:[^(),\n]|\((?:[^()\n]|\([^()\n]*\))*\))*,\s*[^\s)]"


def layer_of(path):
    found = LAYER.match(path)
    return found.group(2) if found else None


def line_of(text, offset):
    return text.count("\n", 0, offset) + 1


def scan(text, pattern, why):
    for match in re.finditer(pattern, text, re.M):
        yield line_of(text, match.start()), why


def rule_silent_mutation(path, text, config):
    if not path.startswith("assets/") or not path.endswith(SCRIPTS):
        return
    yield from scan(
        text,
        r"^[ \t]*await [^\n]*\n(?:[ \t]*\n)*[ \t]*toast\.success\(",
        "a refused call shows nothing here: run it through toast.attempt",
    )


def rule_toast_outside_mutation(path, text, config):
    if not path.startswith("assets/vue/presentation/pages/") or not path.endswith(SCRIPTS):
        return
    yield from scan(text, TOAST_OUTSIDE_MUTATION, "show the success toast through useMutation, not in the page")


def rule_sequential_writes(path, text, config):
    if not path.startswith("assets/vue/presentation/pages/") or not path.endswith(SCRIPTS):
        return
    yield from scan(
        text,
        WRITE_CALL + r"(?:[ \t]*\n)*" + WRITE_CALL,
        "one user action is one request: send the second write with the first, or list the file in allow",
    )


HEADER_ACTIONS = re.compile(r"^        <template #actions>\n(.*?)^        </template>", re.M | re.S)
HEADER_PRIMARY = re.compile(r"<BaseButton\b(?![^>]*\bvariant=)|<(?:BaseButton|ConfirmButton)\b[^>]*\bvariant=\"primary\"")
HEADER_ICON_ONLY = re.compile(r"<IconButton\b|<ConfirmButton\b[^>]*\s:icon=")


def rule_page_header(path, text, config):
    if not path.startswith("assets/vue/presentation/pages/") or not path.endswith(".vue"):
        return
    found = HEADER_ACTIONS.search(text)
    if not found:
        return
    block, start = found.group(1), found.start(1)
    primaries = list(HEADER_PRIMARY.finditer(block))
    if len(primaries) > 1:
        yield line_of(text, start + primaries[1].start()), "a page header holds one primary action: make the others secondary"
    for icon in HEADER_ICON_ONLY.finditer(block):
        yield line_of(text, start + icon.start()), "no icon-only button in a page header: give it a visible label"


def rule_sentinel(path, text, config):
    if not path.startswith("assets/") or not path.endswith(SCRIPTS):
        return
    yield from scan(text, r"\?\?\s*-1\b", "send null for a missing value and let the API answer, not -1")


def rule_remote_message(path, text, config):
    if not path.startswith("src/Integration/Infrastructure/Connector/") or not path.endswith(".php"):
        return
    yield from scan(text, r"throw new [^;]*->getMessage\(\)", "never repeat what the remote answered: give a neutral reason")


def rule_domain_clock(path, text, config):
    if layer_of(path) != "Domain" or not path.endswith(".php"):
        return
    yield from scan(
        text,
        r"new \\?DateTimeImmutable\(\s*(['\"]now['\"])?\s*\)",
        "take the moment as a parameter: the caller has the clock",
    )


def rule_json_decode(path, text, config):
    if not path.endswith(".php") or not path.startswith("src/") or layer_of(path) in ("Infrastructure", "Presentation"):
        return
    yield from scan(text, r"\bjson_decode\s*\(", "decode JSON in Infrastructure or Presentation, not in Domain or Application")


def rule_layout(path, text, config):
    if not path.startswith("src/") or not path.endswith(".php") or path == "src/Kernel.php":
        return
    if layer_of(path) is None:
        yield 1, "put it in src/<Context>/<Domain|Application|Infrastructure|Presentation>/, no layer covers this path"


def rule_save_outside_handler(path, text, config):
    if layer_of(path) != "Application" or path.endswith("Handler.php"):
        return
    yield from scan(text, r"->saveChanges\(\)", "save at the end of a handler, not inside a shared service")


def rule_own_transaction(path, text, config):
    if not path.startswith("src/") or not path.endswith(".php"):
        return
    yield from scan(text, r"^\s*#\[OwnTransaction\b", "list the file in rules.json allow.own-transaction: a route or command that skips the request or console transaction must hold no transaction across its remote calls and save through AtomicChange")


def rule_own_transaction_listed(root, files, config):
    texts = dict(files)
    for path in config.get("allow", {}).get("own-transaction", []):
        if not re.search(r"^\s*#\[OwnTransaction\b", texts.get(path, ""), re.M):
            yield path, 1, "listed in rules.json allow.own-transaction but carries no #[OwnTransaction]: put the attribute back or take the file off the list"


def rule_variant_equality(path, text, config):
    if not path.startswith("src/") or not path.endswith(".php"):
        return
    yield from scan(
        text,
        r"(?i)variant\w*(?:\(\))?\s*[!=]==\s*\$[\w>()-]*variant",
        "compare variants through VariantLabel::same, not ===",
    )


def rule_bare_strings(root, files, config):
    limits = config.get("bareStrings", {})
    for name, limit in limits.items():
        count = sum(
            len(re.findall(r"\bstring \$%s\b" % name, text))
            for path, text in files
            if layer_of(path) == "Domain" and path.endswith(".php")
        )
        if count > limit:
            yield "rules.json", 1, "%d `string $%s` parameters in the Domain, %d allowed: pass a value object" % (count, name, limit)
        elif count < limit:
            yield "rules.json", 1, "%d `string $%s` parameters in the Domain: lower its bareStrings entry from %d" % (count, name, limit)


SPACING_DECLARATION = re.compile(r"(?<![\w-])(?:padding|margin|gap|row-gap|column-gap|inset|top|right|bottom|left)(?:-[\w-]+)?\s*:\s*([^;{}]+)")
SPACING_RAW_LENGTH = re.compile(r"(?<![\w.-])-?(?:\d+\.?\d*|\.\d+)(?:rem|px|em|vw|vh|vmin|vmax|vi|vb|svh|dvh|lvh|ch|ex)\b")
SPACING_TOKEN_USE = re.compile(r"var\(\s*--space-\w+\s*\)")
SPACING_TOKEN_DECLARATION = re.compile(r"(--space-\w+)\s*:\s*(-?[\d.]+)rem\b")
SPACING_HAIRLINES = {"0.0625rem", "-0.0625rem", "0.125rem", "-0.125rem"}
SPACING_SCALE = {0.0625, 0.125, 0.25, 0.5, 0.75, 1, 1.5, 2, 3, 4}


def style_sources(path, text):
    if path.endswith(".css"):
        yield 0, text
    elif path.endswith(".vue"):
        for block in re.finditer(r"<style\b[^>]*>(.*?)</style>", text, re.S):
            yield block.start(1), block.group(1)


def raw_spacings(path, text):
    for offset, css in style_sources(path, text):
        for declaration in SPACING_DECLARATION.finditer(css):
            value = SPACING_TOKEN_USE.sub("", declaration.group(1))
            if any(length not in SPACING_HAIRLINES for length in SPACING_RAW_LENGTH.findall(value)):
                yield line_of(text, offset + declaration.start())


def off_scale_tokens(path, text):
    for offset, css in style_sources(path, text):
        for token in SPACING_TOKEN_DECLARATION.finditer(css):
            if float(token.group(2)) not in SPACING_SCALE:
                yield line_of(text, offset + token.start()), token.group(1)


def ratchet(counted, limits, key, noun, hint):
    for path in sorted(set(counted) | set(limits)):
        lines, limit = counted.get(path, []), limits.get(path, 0)
        if len(lines) > limit:
            yield path, lines[limit], "%d raw %s, the ratchet allows %d: %s" % (len(lines), noun, limit, hint)
        elif len(lines) < limit:
            yield "rules.json", 1, "%s has %d raw %s: lower its %s entry from %d" % (path, len(lines), noun, key, limit)


def rule_spacing_scale(root, files, config):
    counted = {}
    for path, text in files:
        if not path.startswith("assets/"):
            continue
        lines = list(raw_spacings(path, text))
        if lines:
            counted[path] = lines
        for number, name in off_scale_tokens(path, text):
            yield path, number, "%s is off the spacing scale (1, 2, 4, 8, 12, 16, 24, 32, 48, 64 px)" % name
    yield from ratchet(counted, config.get("spacingScale", {}), "spacingScale", "spacing values", "use a --space-* token")


FONT_SIZE_DECLARATION = re.compile(r"(?<![\w-])font-size\s*:\s*([^;{}]+)")
FONT_SIZE_TOKEN_USE = re.compile(r"var\(\s*--font-size[\w-]*\s*\)")


def raw_font_sizes(path, text):
    for offset, css in style_sources(path, text):
        for declaration in FONT_SIZE_DECLARATION.finditer(css):
            if SPACING_RAW_LENGTH.search(FONT_SIZE_TOKEN_USE.sub("", declaration.group(1))):
                yield line_of(text, offset + declaration.start())


def rule_font_size_scale(root, files, config):
    counted = {path: lines for path, text in files if path.startswith("assets/") and (lines := list(raw_font_sizes(path, text)))}
    yield from ratchet(counted, config.get("fontSizeScale", {}), "fontSizeScale", "font sizes", "use a --font-size-* token (add a step to tokens.css when none is within 0.05rem)")


def allowed_files(config, key, flagged, why):
    reasons = config.get(key, {})
    for path, number in flagged:
        if path not in reasons:
            yield path, number, why
    flagged_paths = {path for path, _ in flagged}
    for path in reasons:
        if path not in flagged_paths:
            yield "rules.json", 1, "%s no longer needs its %s entry: remove it" % (path, key)


PLACEHOLDER_BINDING = re.compile(r':placeholder="([^"]*)"')
TRANSLATED_EXAMPLE = re.compile(r"(?:[^?]*\? undefined : )?t\(")
FORM_FIELD_TAG = re.compile(r"<FormField\b(?:[^>\"']|\"[^\"]*\"|'[^']*')*>")


def has_aside(template, offset):
    start = template.rfind("<FormField", 0, offset)
    if start < 0 or "</FormField>" in template[start:offset]:
        return False
    tag = FORM_FIELD_TAG.match(template, start)
    return bool(tag) and ":aside=" in tag.group(0)


def unmarked_defaults(path, text):
    for binding in PLACEHOLDER_BINDING.finditer(text):
        if not TRANSLATED_EXAMPLE.match(binding.group(1)) and not has_aside(text, binding.start()):
            yield path, line_of(text, binding.start())


def rule_computed_default(root, files, config):
    flagged = [hit for path, text in files if path.startswith("assets/vue/") and path.endswith(".vue") for hit in unmarked_defaults(path, text)]
    yield from allowed_files(config, "computedDefault", flagged, "a :placeholder bound to a computed value sits in a FormField whose aside says where the value comes from (suit Marchés): a grey value alone reads as an empty or an already filled field")


ACCENT_BORDER = re.compile(r"(?<![\w-])border[\w-]*\s*:[^;{}]*--color-accent")
ACCENT_STATE = re.compile(r"(?<![a-z])(?:selected|checked|current|done|ready)(?![a-z])|--on(?![a-z])|\[data-state|\[aria-|:hover|:focus")
SELECTOR_SEPARATOR = re.compile(r",(?![^(]*\))")
CSS_RULE = re.compile(r"([^{}]+)\{([^{}]*)\}")


def decorative_accent_borders(path, text):
    for offset, css in style_sources(path, text):
        for block in CSS_RULE.finditer(css):
            border = ACCENT_BORDER.search(block.group(2))
            if border and not all(ACCENT_STATE.search(selector) for selector in SELECTOR_SEPARATOR.split(block.group(1))):
                yield path, line_of(text, offset + block.start(2) + border.start())


def rule_accent_border(root, files, config):
    flagged = [hit for path, text in files if path.startswith("assets/") for hit in decorative_accent_borders(path, text)]
    yield from allowed_files(config, "accentBorder", flagged, "the accent is kept for actions and state: a border using --color-accent needs a selected, checked, current, done, ready, hover or focus selector (a frame that groups items is --color-subtle, --color-danger only while it holds an error)")


def rule_data_table(root, files, config):
    flagged = [(path, line_of(text, text.index("<table"))) for path, text in files if path.startswith("assets/vue/") and path.endswith(".vue") and path != "assets/vue/presentation/components/ui/DataTable.vue" and "<table" in text]
    yield from allowed_files(config, "dataTable", flagged, "tables go through presentation/components/ui/DataTable.vue, which carries the row height, the sticky header, the pagination and the empty cells: no <table> elsewhere")


LIST_ROWS = re.compile(r"<li\b(?:[^>\"']|\"[^\"]*\"|'[^']*')*?\sv-for=")


def rule_plain_list(root, files, config):
    flagged = [(path, line_of(text, row.start())) for path, text in files if path.startswith("assets/vue/") and path.endswith(".vue") and (row := LIST_ROWS.search(text))]
    yield from allowed_files(config, "plainList", flagged, "a list goes through presentation/components/ui/DataTable.vue, which paginates by itself above 20 rows; a list that has a reason not to (editable lines, navigation, a timeline, a few fixed entries) says it in rules.json plainList")


COMPOSABLE_FOLDERS = ("assets/vue/application/", "assets/vue/composables/", "assets/vue/presentation/composables/")


def rule_form_dirty(root, files, config):
    guards = {"useFormDirty"} | {
        os.path.splitext(os.path.basename(path))[0]
        for path, text in files
        if path.startswith(COMPOSABLE_FOLDERS) and ".test." not in path and re.search(r"\buse(?:FormDirty|DirtyReport)\(", text)
    }
    guarded = re.compile(r"\b(?:%s)\s*\(" % "|".join(sorted(guards)))
    flagged = [(path, 1) for path, text in files if path.startswith("assets/vue/") and (path.endswith("Form.vue") or "<form" in text) and not guarded.search(text)]
    yield from allowed_files(config, "formDirty", flagged, "a form reports its unsaved input: call useFormDirty, directly or through a composable that calls it")


BROWSER_TESTS = "e2e/tests"
MOCKING_SPECS = ("load-failure*", "dialogs.spec.js", "page-chrome.spec.js")
ERROR_STATUS = r"\bstatus\s*:[^,}\n]*\b[45]\d\d\b"
ERROR_CONSTANT = re.compile(r"\bconst\s+(\w+)\s*=\s*(?:[45]\d\d\b|\{[^{};]*%s)" % ERROR_STATUS)


def browser_tests(root):
    for folder, _, names in os.walk(os.path.join(root, BROWSER_TESTS)):
        for name in sorted(names):
            if name.endswith((".js", ".ts")):
                path = os.path.relpath(os.path.join(folder, name), root)
                yield path, read_text(root, path)


def rule_mocked_errors(root, files, config):
    specs = dict(browser_tests(root))
    shared = {name for path, text in specs.items() if "/support/" in path for name in ERROR_CONSTANT.findall(text)}
    counted = {}
    for path, text in specs.items():
        name = os.path.basename(path)
        if ".spec." not in name or any(fnmatch.fnmatch(name, exempt) for exempt in MOCKING_SPECS):
            continue
        constants = shared | set(ERROR_CONSTANT.findall(text))
        mocks = re.compile("|".join([ERROR_STATUS] + [r"\b%s\b" % constant for constant in constants]))
        lines = [
            line_of(text, call.start())
            for call in re.finditer(r"\.fulfill\(", text)
            if mocks.search(text[call.end():closing(text, call.end())])
        ]
        if lines:
            counted[path] = lines
    yield from ratchet(counted, config.get("mockedErrors", {}), "mockedErrors", "mocked error answers", "prove a refusal below the browser, or a failed load in a load-failure spec")


def closing(text, start, pair="()"):
    depth, end = 1, start
    while depth and end < len(text):
        depth += {pair[0]: 1, pair[1]: -1}.get(text[end], 0)
        end += 1
    return end


def signatures(text):
    for match in re.finditer(r"\bfunction\s+(\w+)\s*\(", text):
        end = closing(text, match.end())
        yield match.group(1), line_of(text, match.start()), text[match.end():end - 1]


def methods(text, signed=False):
    for match in re.finditer(r"\bfunction\s+(\w+)\s*\(", text):
        tail = re.compile(r"[^{;]*([{;])").match(text, closing(text, match.end()))
        if tail and tail.group(1) == "{":
            start = match.start() if signed else tail.end()
            yield match.group(1), start, text[start:closing(text, tail.end(), "{}") - 1]


def counted(name, signature):
    if name == "__construct" and re.search(r"\b(public|protected|private)\b", signature):
        return len(re.findall(r"\bprivate\b(?:\s+readonly)?\s+[^$,]*\$\w+", signature)), "injected services"
    return len(re.findall(r"\$\w+", signature)), "parameters"


def rule_params(root, files, config):
    limits = dict(config.get("paramLimits", {}))
    for path, text in files:
        if not path.startswith("src/") or not path.endswith(".php"):
            continue
        for name, number, signature in signatures(text):
            key = "%s::%s" % (path, name)
            count, what = counted(name, signature)
            limit = limits.pop(key, None)
            if limit is None and count > MAX_PARAMS:
                yield path, number, "%d %s, %d allowed: split the class or group them in a value object" % (count, what, MAX_PARAMS)
            elif limit is not None and count > limit:
                yield path, number, "%d %s, the ratchet allows %d: never raise it" % (count, what, limit)
            elif limit is not None and count < limit:
                yield "rules.json", 1, "%s has %d %s: lower its paramLimits entry from %d" % (key, count, what, limit)
    for key in limits:
        yield "rules.json", 1, "%s is gone: remove its paramLimits entry" % key


def public_methods(text):
    return [name for name in re.findall(r"\bpublic\s+(?:static\s+)?function\s+(\w+)", text) if name not in ("__construct", "__invoke")]


def rule_public_methods(root, files, config):
    limits = dict(config.get("publicMethodLimits", {}))
    for path, text in files:
        if not fnmatch.fnmatch(path, "src/*/Application/*.php") or path.endswith("Handler.php"):
            continue
        count = len(public_methods(text))
        limit = limits.pop(path, {}).get("max")
        if limit is None and count > MAX_PUBLIC_METHODS:
            yield path, 1, "%d public methods, %d allowed: a service answers one question, split it" % (count, MAX_PUBLIC_METHODS)
        elif limit is not None and count > limit:
            yield path, 1, "%d public methods, the ratchet allows %d: never raise it" % (count, limit)
        elif limit is not None and count < limit:
            yield "rules.json", 1, "%s has %d public methods: lower its publicMethodLimits entry from %d" % (path, count, limit)
    for path in limits:
        yield "rules.json", 1, "%s is gone: remove its publicMethodLimits entry" % path


def rule_port_size(root, files, config):
    for path, text in files:
        if not path.startswith(CONNECTORS) or not path.endswith(".php"):
            continue
        port = re.search(r"^interface\s+(\w+)", text, re.M)
        count = len(list(signatures(text))) if port else 0
        if count > MAX_PORT_METHODS:
            yield path, line_of(text, port.start()), "%s has %d methods, %d allowed: a port grows by adding a port" % (port.group(1), count, MAX_PORT_METHODS)


def default_limit(path):
    if fnmatch.fnmatch(path, HANDLER[0]):
        return HANDLER[1]
    for folder, limits in MAX_LINES.items():
        if path.startswith(folder):
            return limits.get(os.path.splitext(path)[1])
    return None


def rule_file_size(root, files, config):
    limits = dict(config.get("fileLimits", {}))
    scripts = [(path, read_text(root, path)) for path in sorted(glob.glob(TESTS + "**/*.py", root_dir=root, recursive=True))]
    for path, text in files + scripts:
        lines = len(text.splitlines())
        limit = limits.pop(path, None)
        default = default_limit(path)
        if limit is None and default is not None and lines > default:
            yield path, 1, "%d lines, %d allowed: split it" % (lines, default)
        elif limit is not None and default is not None and path.startswith(TESTS) and lines <= default:
            yield "rules.json", 1, "%s has %d lines, %d allowed: remove its fileLimits entry" % (path, lines, default)
        elif limit is not None and lines < limit:
            yield "rules.json", 1, "%s has %d lines: lower its fileLimits entry from %d" % (path, lines, limit)
    for path in limits:
        if not os.path.isfile(os.path.join(root, path)):
            yield "rules.json", 1, "%s is gone: remove its fileLimits entry" % path


def rule_claude_guide(root, files, config):
    text = read_text(root, "CLAUDE.md")
    limit = config.get("claudeMdMaxBytes")
    size = len(text.encode("utf-8"))
    if limit is not None and size > limit:
        yield "CLAUDE.md", 1, "%d bytes, %d allowed: move the rules a ticket rarely needs into docs/guides/" % (size, limit)
    folder = os.path.join(root, "docs", "guides")
    names = sorted(name for name in os.listdir(folder) if name.endswith(".md")) if os.path.isdir(folder) else []
    for name in names:
        if "docs/guides/%s" % name not in text:
            yield "docs/guides/" + name, 1, "link it from CLAUDE.md with when to read it"


def rule_converted_folder(root, files, config):
    paths = [path for path, _ in files if path.startswith("assets/")]
    converted = {os.path.dirname(path) for path in paths if path.endswith(".ts")}
    flagged = [(path, 1) for path in paths if path.endswith(".js") and os.path.dirname(path) in converted]
    yield from allowed_files(config, "jsInConvertedFolder", flagged, "write it in TypeScript: this folder is converted")


def rule_typed_pages(root, files, config):
    for path, text in files:
        if re.match(r"assets/vue/presentation/pages/[^/]+\.vue$", path) and 'lang="ts"' not in text:
            yield path, 1, 'write the page with <script setup lang="ts">'


def rule_merge_keys(root, files, config):
    for path, keys in config.get("mergeKeys", {}).items():
        text = dict(files).get(path)
        match = re.search(r"function mergeObstacleWith\(.*?\n    }\n", text or "", re.S)
        if match is None:
            yield "rules.json", 1, "%s has no mergeObstacleWith: fix or remove its mergeKeys entry" % path
            continue
        for key in keys:
            if not re.search(r"->%s\b" % key, match.group(0)):
                yield path, line_of(text, match.start()), "mergeObstacleWith ignores `%s`: say whether orders that differ on it may merge" % key


def within(path, globs):
    return any(fnmatch.fnmatch(path, glob) for glob in globs)


def rule_single_writer(root, files, config):
    for entry in config.get("singleWriter", []):
        path, why = entry["file"], entry["reason"]
        text = dict(files).get(path)
        if text is None:
            yield "rules.json", 1, "%s is gone: remove its singleWriter entry" % path
            continue
        names = "|".join(re.escape(name) for name in entry["props"])
        write = re.compile(r"\$this->(?:%s)(?:\[[^\]]*\])?\s*[-+.]?=(?!=)|\$this->(?:%s)->(?:add|removeElement|clear)\(" % (names, names))
        mustCall = entry.get("mustCall")
        found = set()
        for name, offset, body in methods(text):
            found.add(name)
            hit = write.search(body)
            if hit and name not in entry["writers"]:
                yield path, line_of(text, offset + hit.start()), "%s() changes %s, only %s may: %s" % (name, ", ".join(entry["props"]), ", ".join(entry["writers"]), why)
            elif hit and mustCall and not re.search(r"\b%s\(" % re.escape(mustCall), body):
                yield path, line_of(text, offset + hit.start()), "%s() must call %s(): %s" % (name, mustCall, why)
        for name in entry["writers"]:
            if name not in found:
                yield "rules.json", 1, "%s::%s is gone: remove it from its singleWriter entry" % (path, name)


def rule_must_call(root, files, config):
    for entry in config.get("mustCall", []):
        path, call, why = entry["file"], entry["call"], entry["reason"]
        text = dict(files).get(path)
        if text is None:
            yield "rules.json", 1, "%s is gone: remove its mustCall entry" % path
            continue
        bodies = {name: (offset, body) for name, offset, body in methods(text)}
        for name in entry["methods"]:
            if name not in bodies:
                yield "rules.json", 1, "%s::%s is gone: remove it from its mustCall entry" % (path, name)
            elif not re.search(r"\b%s\(" % re.escape(call), bodies[name][1]):
                yield path, line_of(text, bodies[name][0]), "%s() must call %s(): %s" % (name, call, why)


def rule_only_callers(root, files, config):
    for entry in config.get("onlyCallers", []):
        pattern = entry.get("pattern", r"(?:->|::)%s\(" % re.escape(entry["method"]))
        why = "%s() may only be called from %s: %s" % (entry["method"], ", ".join(entry["allowed"]), entry["reason"])
        for path, text in files:
            if not within(path, entry["allowed"]):
                for number, message in scan(text, pattern, why):
                    yield path, number, message


def refused_at(entry, text):
    pattern, unless = re.compile(entry["pattern"], re.M), entry.get("unless")
    scopes = methods(text, entry.get("withSignature", False)) if entry.get("perMethod") else [("", 0, text)]
    for _, offset, body in scopes:
        hit = pattern.search(body)
        if hit and not (unless and re.search(unless, body, re.M)):
            yield offset + hit.start()


def rule_restricted(root, files, config):
    for entry in config.get("restricted", []):
        for path, text in files:
            if not within(path, entry["paths"]) or within(path, entry.get("allow", [])):
                continue
            for offset in refused_at(entry, text):
                yield path, line_of(text, offset), "%s: %s" % (entry["pattern"], entry["reason"])


def rule_restricted_exceptions(root, files, config):
    for entry in config.get("restricted", []):
        allow = entry.get("allow", [])
        for exception in allow:
            covered = (text for path, text in files if within(path, [exception]) and within(path, entry["paths"]))
            if not any(next(refused_at(entry, text), None) is not None for text in covered):
                yield "rules.json", 1, "%s no longer needs its exception to %s: remove it" % (exception, entry["pattern"])
        for exception in entry.get("allowReasons", {}):
            if exception not in allow:
                yield "rules.json", 1, "%s has a reason but no exception to %s: remove its allowReasons entry" % (exception, entry["pattern"])


def rule_get_handler_writes(root, files, config):
    texts = dict(files)
    allowed = config.get("getHandlersThatWrite", {})
    for path, text in files:
        if not within(path, ["src/*/Presentation/*Controller.php"]) or not re.search(r"methods: \['GET'", text):
            continue
        for used in re.findall(r"^use App\\([\w\\]+);", text, re.M):
            handler = "src/%s.php" % used.replace("\\", "/")
            body = texts.get(handler, "")
            hit = re.search(r"->(?:saveChanges|apply)\(", body)
            if hit and handler not in allowed:
                yield path, 1, "%s calls %s and a GET route uses it: a GET writes nothing, so make the route a POST, PUT, PATCH or DELETE or list the handler in rules.json getHandlersThatWrite with a reason" % (handler, hit.group(0))
    for handler in allowed:
        if handler not in texts:
            yield "rules.json", 1, "%s is gone: remove it from getHandlersThatWrite" % handler


def conflict_keys(root, language):
    path = os.path.join(root, "translations", "exceptions+intl-icu.%s.yaml" % language)
    if not os.path.isfile(path):
        return set()
    with open(path, encoding="utf-8") as handle:
        block = re.search(r"^conflict:\n((?:[ \t]+[^\n]*\n|\n)*)", handle.read(), re.M)
    return set(re.findall(r"^    (\w+):", block.group(1), re.M)) if block else set()


def unique_constraints(path, text):
    for match in re.finditer(r"#\[ORM\\(UniqueConstraint|Index)\((.*?)\)\]", text, re.S):
        if match.group(1) == "UniqueConstraint" or re.search(r"'unique'\s*=>\s*true", match.group(2)):
            name = re.search(r"\bname:\s*'(\w+)'", match.group(2))
            yield line_of(text, match.start()), name.group(1) if name else None


def unique_columns(text):
    lines = text.split("\n")
    for index, line in enumerate(lines):
        block = []
        for above in range(index, -1, -1):
            if not lines[above].lstrip().startswith("#["):
                break
            block.append(lines[above])
        if "unique: true" in line and not any("ORM\\Id" in attribute for attribute in block):
            yield index + 1


def rule_unique_conflicts(root, files, config):
    keys = {language: conflict_keys(root, language) for language in ("fr", "en")}
    columns = config.get("uniqueColumns", {})
    for path, text in files:
        if not path.startswith("src/"):
            continue
        for number, name in unique_constraints(path, text):
            if name is None:
                yield path, number, "unique constraint without a name: name it so it can carry a conflict message"
                continue
            for language, present in keys.items():
                if name not in present:
                    yield path, number, "unique constraint %s has no conflict.%s message in translations/exceptions+intl-icu.%s.yaml: the 409 would show the generic one" % (name, name, language)
        if path not in columns:
            for number in unique_columns(text):
                yield path, number, "unique column outside the id: add a named UniqueConstraint with its conflict message, or list the file in uniqueColumns with the reason the generic message is enough"


ENV_PROCESSORS = r"%env\(([^)]*)\)%"
ENV_AUTOWIRE = r"#\[Autowire\(env:\s*'(\w+)'"
PACKAGE_ENV = {
    "mossyleaf-studio/sign-in-bundle": (
        "OIDC_CLIENT_ID", "OIDC_CLIENT_SECRET", "OIDC_AUTHORIZE_URL", "OIDC_TOKEN_URL", "OIDC_USERINFO_URL", "OIDC_LOGOUT_URL",
    ),
}
ENTRYPOINT = "docker/php/docker-entrypoint.sh"


def read_text(root, path):
    full = os.path.join(root, path)
    if not os.path.isfile(full):
        return ""
    with open(full, encoding="utf-8") as handle:
        return handle.read()


def config_texts(root):
    for folder, _, names in sorted(os.walk(os.path.join(root, "config"))):
        for name in sorted(names):
            if name.endswith((".yaml", ".php")):
                path = os.path.relpath(os.path.join(folder, name), root)
                yield path, read_text(root, path)


def env_reads(root, files):
    sources = [(path, text) for path, text in files if path.startswith("src/") and path.endswith(".php")]
    for path, text in list(config_texts(root)) + sources:
        for match in re.finditer(ENV_PROCESSORS, text):
            *processors, name = match.group(1).split(":")
            yield path, line_of(text, match.start()), name, "default" in processors
        for match in re.finditer(ENV_AUTOWIRE, text):
            yield path, line_of(text, match.start()), match.group(1), False
    composer = read_text(root, "composer.json")
    for package, names in PACKAGE_ENV.items():
        if '"%s":' % package in composer:
            for name in names:
                yield "composer.json", line_of(composer, composer.index('"%s":' % package)), name, False


def rule_deploy_env(root, files, config):
    reads = list(env_reads(root, files))
    required = {name for _, _, name, optional in reads if not optional}
    deployed = set(re.findall(r"^(\w+)=", read_text(root, "deploy/.env.dist"), re.M))
    outside = config.get("envOutsideDeploy", {})
    for path, number, name, optional in reads:
        if not optional and name not in deployed and name not in outside:
            yield path, number, "%s is read here but deploy/.env.dist does not list it: add it there (empty for a secret) or to rules.json envOutsideDeploy with the reason prod does not need it" % name
    for name in sorted(set(outside) - {name for _, _, name, _ in reads}):
        yield "rules.json", 1, "%s is listed in envOutsideDeploy but nothing reads it: take it off the list" % name
    script = read_text(root, ENTRYPOINT)
    line = re.search(r'^\s*REQUIRED_ENV="([^"]*)"', script, re.M)
    named = set(line.group(1).split()) if line else set()
    for name in sorted((required & deployed) - named):
        yield ENTRYPOINT, line_of(script, line.start()) if line else 1, "%s is read by the app and listed in deploy/.env.dist: name it in REQUIRED_ENV so the production container refuses to start without it" % name


DIALOG_BARE_WORDS = {"ok", "oui", "yes", "valider", "confirmer", "confirmer ?", "confirm", "confirm?"}
DIALOG_DOUBTS = ("êtes-vous sûr", "etes-vous sur", "are you sure")


def rule_dialog_wording(root, files, config):
    base = os.path.join(root, "assets/vue/i18n")
    if not os.path.isdir(base):
        return
    for language in sorted(os.listdir(base)):
        folder = os.path.join(base, language)
        for name in sorted(os.listdir(folder) if os.path.isdir(folder) else []):
            if not name.endswith(".json"):
                continue
            with open(os.path.join(folder, name), encoding="utf-8") as handle:
                entries = list(leaves(json.load(handle)))
            for key, value in entries:
                text = value.strip().lower()
                if text in DIALOG_BARE_WORDS or any(doubt in text for doubt in DIALOG_DOUBTS):
                    yield "assets/vue/i18n/%s/%s" % (language, name), 1, "%s.%s reads « %s »: a button names its action (verb + object) and a confirmation states its consequence, never OK/Oui/Valider/Confirmer or « Êtes-vous sûr »" % (name[:-5], key, value)


WORKSPACE_ROWS = "tests/Functional/Identity/Application/WorkspaceFiltersTest.php"
WORKSPACE_SCOPED = re.compile(r"\b(?:WorkspaceScope|WorkspaceContext)\s+\$\w+")
PHP_STRING = re.compile(r"<<<'?(\w+)'?\n(.*?)\n[ \t]*\1\b|'((?:[^'\\]|\\.)*)'|\"((?:[^\"\\]|\\.)*)\"", re.S)
SQL_STATEMENT = re.compile(r"\b(?:SELECT|UPDATE\s+\S+\s+SET|DELETE\s+FROM)\b", re.I)
WORKSPACE_CONDITION = re.compile(r"\bworkspace_id\s*=\s*:workspace\b")


def unnamed_readers(files):
    rows = set(re.findall(r"^\s*yield '(\w+::\w+)", dict(files).get(WORKSPACE_ROWS, ""), re.M))
    for path, text in files:
        if not fnmatch.fnmatch(path, "src/*/Infrastructure/Persistence/*.php") or not WORKSPACE_SCOPED.search(text):
            continue
        for match in re.finditer(r"\bpublic\s+(?:static\s+)?function\s+(\w+)\s*\(", text):
            reader = "%s::%s" % (os.path.basename(path)[:-4], match.group(1))
            returns_nothing = re.match(r"\s*:\s*void\b", text[closing(text, match.end()):])
            if match.group(1) != "__construct" and not returns_nothing and reader not in rows:
                yield reader, path, line_of(text, match.start())


def rule_workspace_reader_rows(root, files, config):
    reasons = config.get("workspaceReaders", {})
    unnamed = list(unnamed_readers(files))
    for reader, path, number in unnamed:
        if reader not in reasons:
            yield path, number, "%s reads under a workspace and no row of %s names it: add one (arrange in one workspace, read from another)" % (reader, WORKSPACE_ROWS)
    for reader in sorted(set(reasons) - {reader for reader, _, _ in unnamed}):
        yield "rules.json", 1, "%s no longer needs its workspaceReaders entry: remove it" % reader


def rule_workspace_sql(root, files, config):
    tables = {
        table
        for path, text in files
        if fnmatch.fnmatch(path, "src/*/Domain/*.php") and re.search(r"\bWorkspace \$workspace\b", text)
        for table in re.findall(r"#\[ORM\\Table\(name: '`?(\w+)", text)
    }
    read = re.compile(r"\b(?:FROM|JOIN|UPDATE)\s+(?:\\?[\"`])?(?:(?:%s)\b|%%(?:\d+\$)?s|\{\$)" % "|".join(sorted(tables)), re.I)
    flagged = []
    for path, text in files:
        if not fnmatch.fnmatch(path, "src/*/Infrastructure/*.php"):
            continue
        for literal in PHP_STRING.finditer(text):
            statement = literal.group(2) or literal.group(3) or literal.group(4) or ""
            if SQL_STATEMENT.search(statement) and read.search(statement) and not WORKSPACE_CONDITION.search(statement):
                flagged.append((path, line_of(text, literal.start())))
    yield from allowed_files(config, "workspaceSql", flagged, "raw SQL on a table that owns workspace_id: filter on `workspace_id = :workspace`, or list the file in rules.json workspaceSql with why its rows are already scoped")


PER_FILE = {
    "silent-mutation": rule_silent_mutation,
    "toast-outside-mutation": rule_toast_outside_mutation,
    "sequential-writes": rule_sequential_writes,
    "page-header": rule_page_header,
    "sentinel": rule_sentinel,
    "remote-message": rule_remote_message,
    "domain-clock": rule_domain_clock,
    "json-decode": rule_json_decode,
    "layout": rule_layout,
    "save-outside-handler": rule_save_outside_handler,
    "variant-equality": rule_variant_equality,
    "own-transaction": rule_own_transaction,
}

REFUSAL_FILE = "src/*/Domain/Exception/*.php"
REFUSAL_CLASS = re.compile(r"^(abstract |final )?(?:readonly )?class (\w+)", re.M)
REFUSAL_NAMED = re.compile(r"\bnew\s+(?:[\w\\]*\\)?(\w+)|\b(\w+)::class\b|\bcatch\s*\(([^)$]*)")


def refusals(files):
    for path, text in files:
        found = REFUSAL_CLASS.search(text) if fnmatch.fnmatch(path, REFUSAL_FILE) else None
        if found:
            yield found.group(2), path, found.group(1) == "abstract "


def named_classes(text):
    for match in REFUSAL_NAMED.finditer(text):
        for name in re.findall(r"\w+", match.group(match.lastindex)):
            yield name, match.start()


def rule_refusal_proven(root, files, config):
    concrete = {name: path for name, path, abstract in refusals(files) if not abstract}
    proven = {name for path, text in files if path.startswith("tests/Unit/") for name, _ in named_classes(text)}
    allowed = config.get("unprovenRefusals", {})
    for name, path in sorted(concrete.items()):
        if name not in proven and name not in allowed:
            yield path, 1, "%s is asserted by no test of tests/Unit: prove it on the object that throws it" % name
    for name, entry in allowed.items():
        if name not in concrete or name in proven:
            yield "rules.json", 1, "%s no longer needs its unprovenRefusals entry: remove it" % name
        elif not entry.get("reason") or name not in {found for found, _ in named_classes(read_text(root, entry.get("test", "")))}:
            yield "rules.json", 1, "unprovenRefusals %s needs a reason and the test that names it" % name


def rule_precise_refusal(root, files, config):
    abstract = {name for name, _, is_abstract in refusals(files) if is_abstract}
    for path, text in files:
        if not path.startswith("tests/") or not path.endswith("Test.php"):
            continue
        for name, offset in named_classes(text):
            if name in abstract:
                yield path, line_of(text, offset), "%s is abstract, any refusal of its family passes: expect the concrete exception" % name


def refusals_asserted(files, pattern):
    owned = {name for name, _, abstract in refusals(files) if not abstract} - {"NotFound"}
    asserted = {}
    for path, text in files:
        if fnmatch.fnmatch(path, pattern):
            for name, _ in named_classes(text):
                if name in owned:
                    asserted.setdefault(name, set()).add(path)
    return asserted


def rule_layered_refusal(root, files, config):
    unit = refusals_asserted(files, "tests/Unit/*Test.php")
    application = refusals_asserted(files, "tests/Functional/*/Application/*Test.php")
    reasons = config.get("layeredRefusals", {})
    for name in sorted(set(unit) & set(application)):
        if not reasons.get(name):
            yield min(application[name]), 1, "%s is already asserted in tests/Unit: a use-case test proves what the handler adds, else list it in layeredRefusals with that reason" % name
    for name in sorted(set(reasons) - (set(unit) & set(application))):
        yield "rules.json", 1, "%s no longer needs its layeredRefusals entry: remove it" % name


def rule_refusal_owner(root, files, config):
    unit = refusals_asserted(files, "tests/Unit/*Test.php")
    limits = config.get("refusalOwners", {})
    for name in sorted(set(unit) | set(limits)):
        count, limit = len(unit.get(name, ())), limits.get(name, 1)
        if count > limit:
            yield max(unit[name]), 1, "%s is asserted by %d unit test classes, %d allowed: assert it in the test of the object that owns it" % (name, count, limit)
        elif name in limits and count < limit:
            yield "rules.json", 1, "%s is asserted by %d unit test classes: lower its refusalOwners entry from %d, or remove it at 1" % (name, count, limit)


ISOLATION_TEST = re.compile(r"\bfunction\s+(test\w*(?:AnotherWorkspace|OtherWorkspace)\w*)")


def rule_isolation_test(root, files, config):
    reasons = config.get("isolationTests", {})
    found = set()
    for path, text in files:
        if path.startswith("tests/") and path.endswith("Test.php") and path != WORKSPACE_ROWS:
            for match in ISOLATION_TEST.finditer(text):
                test = "%s::%s" % (os.path.basename(path)[:-4], match.group(1))
                found.add(test)
                if not reasons.get(test):
                    yield path, line_of(text, match.start()), "%s is a workspace isolation test: give its query a row in %s, or list it in isolationTests with why it needs its own scenario" % (test, WORKSPACE_ROWS)
    for test in sorted(set(reasons) - found):
        yield "rules.json", 1, "%s no longer needs its isolationTests entry: remove it" % test


SELECT = re.compile(r"\{\s*(\w+)\s*,\s*select\s*,")
YAML_LINE = re.compile(r"^( *)([\w.]+):(.*)$")
LITERAL = re.compile(r"^'(\w+)'$")


def select_cases(value):
    selects = []
    for found in SELECT.finditer(value):
        cases = set()
        selects.append((found.group(1), cases))
        position, end = found.end(), block_end(value, found.end())
        while True:
            case = re.compile(r"\s*(\w+)\s*\{").match(value, position)
            if not case or case.end() > end:
                break
            cases.add(case.group(1))
            position = block_end(value, case.end()) + 1
    return selects


def translated_selects(root):
    folder = os.path.join(root, "translations")
    for name in sorted(os.listdir(folder)) if os.path.isdir(folder) else []:
        path, parents = "translations/" + name, []
        domain, language = name.split(".")[0], name.split(".")[-2]
        for number, line in enumerate(read_text(root, path).split("\n"), 1):
            found, message = YAML_LINE.match(line), None
            if found:
                indent = len(found.group(1))
                parents = [parent for parent in parents if parent[0] < indent] + [(indent, found.group(2))]
                message = ".".join(key for _, key in parents)
            yield path, number, domain, language, message, select_cases(line)


def call_arguments(text, start):
    depth, current, found = 0, "", []
    for token in re.finditer(r"""'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|.""", text[start:], re.S):
        piece = token.group(0)
        if piece in (")", "]", "}") and not depth:
            break
        depth += {"(": 1, "[": 1, "{": 1, ")": -1, "]": -1, "}": -1}.get(piece, 0)
        if piece == "," and not depth:
            found.append(current.strip())
            current = ""
        else:
            current += piece
    return found + [current.strip()] if current.strip() else found


def call_sites(files, pattern):
    for path, text in files:
        for found in re.finditer(pattern, text):
            yield path, line_of(text, found.start()), call_arguments(text, found.end())


def call_pattern(call):
    keyword, _, name = call.rpartition(" ")
    return r"(?<![\w$\\])%s\\?(?:\w+\\)*%s\s*\(" % (r"new\s+" if keyword else "", re.escape(name))


def call_values(files, source, forwards, used):
    for path, text in files:
        if not fnmatch.fnmatch(path, source.get("in", "*")):
            continue
        if "method" in source:
            names = {source["named"], *re.findall(r"\b%s\s+\$(\w+)" % source["of"], text)}
            pattern = r"(?:->|\$)(?:%s)(?:\(\))?\s*\??->\s*%s\s*\(" % ("|".join(sorted(names)), source["method"])
        else:
            pattern = call_pattern(source["call"])
        for path, number, passed in call_sites([(path, text)], pattern):
            expression = passed[source["argument"] - 1] if len(passed) >= source["argument"] else ""
            literal = LITERAL.match(expression)
            if literal:
                yield path, number, literal.group(1), None
            elif "%s::%s" % (path, expression) in forwards:
                used.add("%s::%s" % (path, expression))
                yield path, number, None, None
            else:
                yield path, number, None, "passes `%s`, a value the check cannot read: pass a literal, or declare where it comes from" % expression


def enum_values(files, source):
    for path, text in files:
        if path == source["enum"]:
            for found in re.finditer(r"\bcase\s+\w+\s*=\s*'(\w+)'\s*;", text):
                yield path, line_of(text, found.start()), found.group(1), None


def match_values(files, source):
    wanted, function = source["match"].split("::")
    for path, text in files:
        found = re.search(r"function\s+%s\s*\([^)]*\)[^{;]*\{\s*return\s+match\s*\(true\)\s*\{" % function, text) if path == wanted else None
        if not found:
            continue
        for arm in call_arguments(text, found.end()):
            if "=>" not in arm:
                continue
            value = arm.rsplit("=>", 1)[1].strip()
            literal = LITERAL.match(value)
            if literal or value == "null":
                yield path, line_of(text, found.start()), literal.group(1) if literal else None, None
            else:
                yield path, line_of(text, found.start()), None, "returns `%s`, a value the check cannot read: return a literal" % value


def field_values(files, source):
    chosen = [(path, text) for path, text in files if fnmatch.fnmatch(path, source["fields"])]
    for path, number, passed in call_sites(chosen, call_pattern("new ServiceField")):
        literal = LITERAL.match(passed[0]) if passed else None
        secret = [argument for argument in passed if argument.startswith("secret:")]
        if not literal or secret not in ([], ["secret: true"], ["secret: false"]):
            yield path, number, None, "declares a field whose name or secrecy the check cannot read: write literals"
        elif not source.get("secret") or secret == ["secret: true"]:
            yield path, number, literal.group(1), None


def source_values(files, source, forwards, used):
    if "enum" in source:
        return list(enum_values(files, source))
    if "match" in source:
        return list(match_values(files, source))
    if "fields" in source:
        return list(field_values(files, source))
    return list(call_values(files, source, forwards, used))


def passed_values(files, name, entry):
    message = name.rsplit(".", 1)[0]
    throwers = [(path, line_of(text, text.index("'%s'" % message))) for path, text in files if "'%s'" % message in text]
    values, problems, used = {}, [], set()
    for path, number in throwers:
        if path != entry["thrownBy"]:
            problems.append((path, number, "sends %s, but selectValues reads only what %s sends" % (message, entry["thrownBy"])))
    if entry["thrownBy"] not in [path for path, _ in throwers]:
        problems.append(("rules.json", 1, "selectValues %s: thrownBy %s no longer sends %s" % (name, entry["thrownBy"], message)))
    for source in entry["sources"]:
        found = source_values(files, source, entry.get("forwards", []), used)
        if not found:
            problems.append(("rules.json", 1, "selectValues %s: source %s matches nothing any more" % (name, json.dumps(source))))
        for path, number, value, problem in found:
            if problem:
                problems.append((path, number, "%s: %s %s" % (message, path, problem)))
            elif value:
                values.setdefault(value, (path, number))
    for forward in sorted(set(entry.get("forwards", [])) - used):
        problems.append(("rules.json", 1, "selectValues %s: forward %s matches nothing any more" % (name, forward)))
    return values, problems


def rule_select_values(root, files, config):
    declared = config.get("selectValues", {})
    sources = [(path, text) for path, text in files if path.startswith("src/")]
    lines = list(translated_selects(root))
    keys = {(domain, message) for _, _, domain, _, message, selects in lines for parameter, _ in selects if "%s.%s" % (message, parameter) in declared}
    passed = {}
    for name, entry in declared.items():
        passed[name], problems = passed_values(sources, name, entry)
        yield from problems
    present = set()
    for path, number, domain, language, message, selects in lines:
        if selects and not message:
            yield path, number, "a select the check cannot read: write the message on one line, after its key"
            continue
        found = {parameter for parameter, _ in selects}
        absent = {name.rsplit(".", 1)[1] for name in declared if (domain, message) in keys and name.rsplit(".", 1)[0] == message} - found
        for parameter, cases in selects + [(parameter, set()) for parameter in sorted(absent)]:
            name = "%s.%s" % (message, parameter)
            if name not in declared:
                yield path, number, "%s has a select on %s: declare in selectValues of rules.json where its values come from" % (message, parameter)
                continue
            present.add(name)
            cases = cases - {"other"}
            for value in sorted(set(passed[name]) - cases):
                source, line = passed[name][value]
                yield source, line, "%s (%s) has no `%s` case for {%s}, passed by %s: add it in %s" % (message, language, value, parameter, source, path)
            for case in sorted(cases - set(passed[name])):
                yield path, number, "%s (%s): the case `%s` is never passed by the code: remove it from %s" % (message, language, case, path)
    for name in sorted(set(declared) - present):
        yield "rules.json", 1, "selectValues %s matches no message with a select: remove it" % name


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
DOC_MEMBER = re.compile(r"(?<![\w$])([A-Za-z_]\w*)::(\$?[A-Za-z_]\w*)")
DOC_TEST_FILE = re.compile(r"(?<![\w.*…/-])(?:[\w.*…-]+/)*(?:[\w*][\w.*-]*\.(?:spec|test)\.[jt]s|[\w*]+Test(?:\.php)?)(?![\w-])")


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
    sources = [(path, text) for path, text in files if path.startswith(("src/", TESTS)) and path.endswith(".php")]
    sources += [(path, read_text(root, path)) for path in files_under(root, "fixtures", (".php",))]
    classes = php_classes(sources)
    in_src = php_classes([source for source in sources if source[0].startswith("src/")])
    tests = [path for path, _ in sources if path.startswith(TESTS)]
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


PER_REPO = {
    "refusal-proven": rule_refusal_proven,
    "precise-refusal": rule_precise_refusal,
    "layered-refusal": rule_layered_refusal,
    "refusal-owner": rule_refusal_owner,
    "isolation-test": rule_isolation_test,
    "params": rule_params,
    "port-size": rule_port_size,
    "public-methods": rule_public_methods,
    "file-size": rule_file_size,
    "claude-guide": rule_claude_guide,
    "docs-references": rule_docs_references,
    "converted-folder": rule_converted_folder,
    "typed-pages": rule_typed_pages,
    "bare-strings": rule_bare_strings,
    "spacing-scale": rule_spacing_scale,
    "font-size-scale": rule_font_size_scale,
    "computed-default": rule_computed_default,
    "accent-border": rule_accent_border,
    "data-table": rule_data_table,
    "plain-list": rule_plain_list,
    "form-dirty": rule_form_dirty,
    "mocked-errors": rule_mocked_errors,
    "merge-keys": rule_merge_keys,
    "single-writer": rule_single_writer,
    "must-call": rule_must_call,
    "only-callers": rule_only_callers,
    "restricted": rule_restricted,
    "restricted-exceptions": rule_restricted_exceptions,
    "get-handler-writes": rule_get_handler_writes,
    "own-transaction-listed": rule_own_transaction_listed,
    "unique-conflict-messages": rule_unique_conflicts,
    "deploy-env": rule_deploy_env,
    "dialog-wording": rule_dialog_wording,
    "workspace-reader-rows": rule_workspace_reader_rows,
    "workspace-sql": rule_workspace_sql,
    "select-values": rule_select_values,
    "gone-labels": rule_gone_labels,
}
