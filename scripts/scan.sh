#!/usr/bin/env bash
# Scan a Drupal project with the rules of this repository, with Opengrep or Semgrep CE.
#
#   scripts/scan.sh [options] [PATH...]
#
#   --engine opengrep|semgrep   default: opengrep (ENGINE)
#   --format sarif|gitlab-sast|json|text
#                               report written to --output; default: text only (FORMAT)
#   --output FILE               report file for --format (default: report.<ext>)
#   --fail-on error|warning|info|none
#                               exit 1 when a finding of this severity or worse exists;
#                               default: error (FAIL_ON)
#   --rules DIR                 rules directory (default: rules/ next to this script)
#   --exclude PATTERN           repeatable; passed to the engine
#   --known-partial FILE        with --strict: tolerate known parse problems. One entry per line,
#                               `PATH :: ERROR TYPE` (for example `src/A.php :: PartialParsing`),
#                               `#` comments. A listed file with another error type, any other
#                               file, and every timeout still fail
#   --disable-nosem             report findings on lines marked `nosemgrep` too. Use it where the
#                               scanned code is not trusted to suppress its own findings (a
#                               pull request gate); the project's `.semgrepignore` still applies
#   --strict                    also fail (exit 2) when the engine could not fully analyse a file
#                               (parse errors); without it only fatal engine errors and a scan that
#                               reached no file at all stop the job, parse problems are printed
#   --interfile                 Opengrep only: the taint rules also follow input across files and
#                               methods (a controller into a service; --enable-interfile). For a
#                               scheduled report with --fail-on none, not for the gate: slower, and
#                               its findings differ from a per-file scan's (README, Interfile)
#   --interfile-depth N         with --interfile: call chain depth, -1 for no limit (Opengrep's
#                               default: 3); INTERFILE_DEPTH applies to --interfile runs only
#   --timeout SECONDS           per rule and file, whole seconds, 0 for no limit; default 30
#                               (SCAN_TIMEOUT, then OPENGREP_TIMEOUT / SEMGREP_TIMEOUT). The engines'
#                               own default of 5 s fails --strict on a busy shared runner
#   PATH...                     what to scan; default: web/modules/custom web/themes/custom
#                               (Drupal 10 recommended-project layout; DRUPAL_PATHS overrides)
#
# Environment: OPENGREP_BIN / SEMGREP_BIN point to the binary (default: on PATH, then the
# .bin directory of this repository's checkout; CI sets OPENGREP_BIN explicitly).
# The engine never uploads code; Semgrep is started with --metrics=off, Opengrep has no
# telemetry option. Exit codes: 0 ok, 1 findings at or above --fail-on, 2 usage or engine error.
# The YAML parser of both engines rejects some valid *.routing.yml files with non-ASCII text;
# such a file is also scanned from a temporary copy with its values made ASCII, reported under
# its own path (README, Limits).
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ENGINE="${ENGINE:-opengrep}"
FORMAT="${FORMAT:-}"
OUTPUT=""
FAIL_ON="${FAIL_ON:-error}"
RULES="${RULES:-$HERE/../rules}"
EXCLUDES=()
PATHS=()
STRICT=0
NOSEM=0
KNOWN_PARTIAL=""
INTERFILE=0
INTERFILE_DEPTH="${INTERFILE_DEPTH:-}"
DEPTH_GIVEN=0
TIMEOUT="${SCAN_TIMEOUT:-}"
TIMEOUT_FROM=SCAN_TIMEOUT   # what a refusal of the value names

usage() { sed -n '2,43p' "$0" | sed 's/^# \{0,1\}//'; exit 2; }
die() { echo "scan.sh: $*" >&2; exit 2; }

while [ "$#" -gt 0 ]; do
  case "$1" in
    --engine) ENGINE="${2:?}"; shift 2 ;;
    --format) FORMAT="${2:?}"; shift 2 ;;
    --output) OUTPUT="${2:?}"; shift 2 ;;
    --fail-on) FAIL_ON="${2:?}"; shift 2 ;;
    --rules) RULES="${2:?}"; shift 2 ;;
    --exclude) EXCLUDES+=(--exclude "${2:?}"); shift 2 ;;
    --strict) STRICT=1; shift ;;
    --disable-nosem) NOSEM=1; shift ;;
    --interfile) INTERFILE=1; shift ;;
    --interfile-depth) INTERFILE_DEPTH="${2:?}"; DEPTH_GIVEN=1; shift 2 ;;
    --timeout) TIMEOUT="${2:?}"; TIMEOUT_FROM=--timeout; shift 2 ;;
    --known-partial) KNOWN_PARTIAL="${2:?}"; [ -r "$KNOWN_PARTIAL" ] || die "cannot read $KNOWN_PARTIAL"; shift 2 ;;
    -h|--help) usage ;;
    --*) die "unknown option $1" ;;
    *) PATHS+=("$1"); shift ;;
  esac
done

if [ "${#PATHS[@]}" -eq 0 ]; then
  # shellcheck disable=SC2206
  PATHS=(${DRUPAL_PATHS:-web/modules/custom web/themes/custom})
fi
[ -d "$RULES" ] || die "rules directory not found: $RULES"
case "$FAIL_ON" in error|warning|info|none) ;; *) die "--fail-on must be error, warning, info or none" ;; esac
# INTERFILE_DEPTH in the environment applies to --interfile runs only; the option without it is a mistake.
[ "$DEPTH_GIVEN" = 1 ] && [ "$INTERFILE" = 0 ] && die "--interfile-depth needs --interfile"
if [ "$INTERFILE" = 1 ] && [ -n "$INTERFILE_DEPTH" ]; then
  [[ "$INTERFILE_DEPTH" =~ ^(-1|[0-9]+)$ ]] || die "--interfile-depth must be a whole number >= 0, or -1 for no limit"
fi

case "$ENGINE" in
  # Never a path relative to the current directory: that would run whatever a scanned
  # project (a pull request) puts there. PATH, an explicit OPENGREP_BIN, or .bin next to this checkout.
  opengrep) BIN="${OPENGREP_BIN:-$(command -v opengrep || true)}"; [ -x "${BIN:-}" ] || BIN="$HERE/../.bin/opengrep" ;;
  semgrep)  BIN="${SEMGREP_BIN:-$(command -v semgrep || true)}" ;;
  *) die "--engine must be opengrep or semgrep" ;;
esac
[ "$INTERFILE" = 1 ] && [ "$ENGINE" != opengrep ] \
  && die "--interfile needs --engine opengrep: Semgrep CE has no cross-file (interfile) analysis"
[ -x "${BIN:-}" ] || die "$ENGINE binary not found (opengrep: scripts/install-opengrep.sh)"

# A timeout fails --strict (the file was not analysed), so the limit is set here, not left to
# the engine's 5 s: a rule that takes 1 s on a developer's machine can pass 5 s on a shared CI
# runner under load. The engine's own variable still works when SCAN_TIMEOUT / --timeout is unset.
if [ -z "$TIMEOUT" ]; then
  if [ "$ENGINE" = opengrep ]; then TIMEOUT_FROM=OPENGREP_TIMEOUT; else TIMEOUT_FROM=SEMGREP_TIMEOUT; fi
  TIMEOUT="${!TIMEOUT_FROM:-30}"
fi
[[ "$TIMEOUT" =~ ^[0-9]+$ ]] || die "$TIMEOUT_FROM must be a whole number of seconds (0 for no limit)"
ARGS=(scan --config "$RULES" --timeout "$TIMEOUT")
[ "$ENGINE" = semgrep ] && ARGS+=(--metrics=off --disable-version-check)
[ "$NOSEM" = 1 ] && ARGS+=(--disable-nosem)
# Interfile needs the flag and `options.taint_interfile: true` in a rule (the taint rules have it).
if [ "$INTERFILE" = 1 ]; then
  ARGS+=(--enable-interfile)
  [ -n "$INTERFILE_DEPTH" ] && ARGS+=(--interfile-depth="$INTERFILE_DEPTH")
fi

# Existing paths only: a project without a theme directory is not an error.
SCAN=()
for p in "${PATHS[@]}"; do [ -e "$p" ] && SCAN+=("$p"); done
[ "${#SCAN[@]}" -gt 0 ] || die "none of the paths exist: ${PATHS[*]}"

# Drupal keeps PHP in .module, .install, .inc, .theme, .profile and .engine files. The engine
# knows a language only by extension and skips them without a word, so they are passed as
# explicit targets with --scan-unknown-extensions. An explicit target bypasses .semgrepignore:
# its patterns are applied here with git (in a git checkout), so an ignored directory stays
# ignored. Without .semgrepignore every such file is scanned, tests included.
JSON="$(mktemp)"
DRUPAL_PHP=()
LIST="$(mktemp)"; KEPT="$(mktemp)"; COPIES="$(mktemp -d)"; MAP="$(mktemp)"; REFUSED="$(mktemp)"
trap 'rm -rf "$JSON" "$LIST" "$KEPT" "$COPIES" "$MAP" "$REFUSED"' EXIT
IS_GIT=0; git rev-parse --git-dir >/dev/null 2>&1 && IS_GIT=1
# In a checkout, the tracked files: the engine itself scans only those, so an untracked file
# does not count where a clean CI checkout would not have it. Elsewhere (no checkout, or git
# refuses it) every file: one file too many is the safe error.
if [ "$IS_GIT" = 1 ]; then
  git ls-files -z -- "${SCAN[@]}" > "$LIST" || die "git ls-files failed"
else
  find "${SCAN[@]}" -type f -print0 > "$LIST" || die "find failed"
fi
python3 -I -c '
import sys
names = sys.stdin.buffer.read().split(b"\0")
ext = (b".module", b".install", b".inc", b".theme", b".profile", b".engine")
sys.stdout.buffer.write(b"".join(n + b"\0" for n in names if n.endswith(ext)))
' < "$LIST" > "$KEPT" || die "listing the Drupal PHP files failed"
cp "$KEPT" "$LIST"
if [ -s "$LIST" ] && [ -f .semgrepignore ] && [ "$IS_GIT" = 1 ]; then
  # Exit 1 of check-ignore means "nothing ignored"; anything above it is an error, and an error
  # must not quietly drop every file from the scan.
  rc=0
  git -c core.excludesFile="$PWD/.semgrepignore" check-ignore --no-index -z -v -n --stdin \
    < "$LIST" > "$KEPT" || rc=$?
  [ "$rc" -le 1 ] || die "git check-ignore failed (exit $rc)"
  python3 -I -c '
import os, sys
fields = sys.stdin.buffer.read().split(b"\0")
own = os.fsencode(sys.argv[1])
skipped = []
# Records of four fields: source, line, pattern, path. A file is dropped only when the match
# comes from .semgrepignore and is not a negation (`!pattern` re-includes it). A match from a
# .gitignore that git checks too keeps the file: scanning one file too many is the safe error.
for i in range(0, len(fields) - 3, 4):
    source, pattern, path = fields[i], fields[i + 2], fields[i + 3]
    if pattern and not pattern.startswith(b"!") and os.path.realpath(source) == own:
        skipped.append(path.decode(errors="replace"))
    else:
        sys.stdout.buffer.write(path + b"\0")
if skipped:
    print(f"note: {len(skipped)} Drupal PHP file(s) skipped by .semgrepignore: " + ", ".join(skipped[:10])
          + (" ..." if len(skipped) > 10 else ""), file=sys.stderr)
' "$(realpath .semgrepignore)" < "$KEPT" > "$LIST" || die "applying .semgrepignore failed"
fi
# `./` in front: a file named like an option (`--exclude=...`) stays a file for the engine.
while IFS= read -r -d '' f; do
  case "$f" in /*|./*) ;; *) f="./$f" ;; esac
  DRUPAL_PHP+=("$f")
done < "$LIST"
[ "${#DRUPAL_PHP[@]}" -gt 0 ] && ARGS+=(--scan-unknown-extensions)

# Routing files with non-ASCII bytes: the engine's YAML parser fails on some non-ASCII
# characters (`ř` in single quotes, `ě` in double quotes, a plain scalar that starts with `ř`,
# ...) and then skips the whole file. Such a file also gets a copy in which only values change:
# each non-ASCII character of a value (quoted, plain, or an item of a flow sequence) becomes `z`,
# a letter that means nothing to YAML (`?`, `-` or `:` with a space are syntax; `x`, `b`, `o`
# after a `0` make a number). Keys, anchors, aliases, tags and comments stay byte for byte, so no
# two routes can merge, and every line keeps its number. The file is read line by line against a
# small subset of YAML (`key: value`, `- item`, comments, one-line quoted scalars and flow
# sequences): a file outside it gets no copy, and neither does one with a non-ASCII character in
# a quoted key or on a line with an anchor, alias or tag, invalid UTF-8, a character that is a
# line break for YAML (U+0085, U+2028, U+2029, a lone CR) or a byte order mark after the start. Which of the two counts is decided after the scan, from the files the
# engine reached, so its own .semgrepignore and git rules decide here too. MAP: copy NUL original;
# REFUSED: file NUL reason, for the files that get no copy.
find "${SCAN[@]}" -type f -name '*.routing.yml' -print0 > "$KEPT" || die "find failed"
python3 -I - "$COPIES" "$MAP" "$KEPT" "$REFUSED" <<'PY' || die "copying routing files with non-ASCII text failed"
import os, re, sys
copies, out, refused = sys.argv[1], open(sys.argv[2], "wb"), open(sys.argv[4], "wb")
END = re.compile(r"([ \t]+#.*)?[ \t]*")          # what may follow a value: a comment
PLAIN_ITEM = re.compile(r"""[^\s,\[\]{}#:&*!|>'"%@`?-][^,\[\]{}#:]*""")
PLAIN_KEY = re.compile(r"""[^\s,\[\]{}#&*!|>'"%@`?:-][^#]*?[ \t]*:(?=[ \t]|$)""")

def x(text):
    return "".join("z" if ord(c) > 0x7f else c for c in text)

def quoted(s, i):
    """The quoted scalar at s[i], closed on this line: (end, text with x), else None."""
    q, j = s[i], i + 1
    while j < len(s):
        c = s[j]
        if c == "\\" and q == '"':
            if j + 1 >= len(s) or ord(s[j + 1]) > 0x7f:
                return None
            j += 2
            continue
        if c == q:
            if q == "'" and s[j + 1:j + 2] == "'":
                j += 2
                continue
            return j + 1, q + x(s[i + 1:j]) + q
        j += 1
    return None

def flow(s, i):
    """The flow sequence at s[i], closed on this line, of quoted or plain items."""
    j, parts = i + 1, ["["]
    while True:
        m = re.compile(r"[ \t]*").match(s, j)
        parts.append(m.group())
        j = m.end()
        if j < len(s) and s[j] == "]":
            return j + 1, "".join(parts) + "]"
        if j < len(s) and s[j] in "'\"":
            r = quoted(s, j)
            if r is None:
                return None
            j, text = r
        else:
            m = PLAIN_ITEM.match(s, j)
            if not m:
                return None
            j, text = m.end(), x(m.group())
        parts.append(text)
        m = re.compile(r"[ \t]*[,\]]").match(s, j)
        if not m:
            return None
        if m.group().endswith("]"):
            return m.end(), "".join(parts) + m.group()
        parts.append(m.group())
        j = m.end()

def value(s, i):
    """The rest of the line from i, a value; the new text or None."""
    m = re.compile(r"[ \t]*").match(s, i)
    j = m.end()
    if END.fullmatch(s, i):
        return s[i:]
    c = s[j]
    if c in "'\"":
        r = quoted(s, j)
    elif c == "[":
        r = flow(s, j)
    elif c in "&*!":            # anchor, alias, tag: only when the line is plain ASCII
        return s[i:] if s.isascii() and not re.search(r"""['"\[\]{}|>]""", s[j:]) else None
    elif c in "{|>%@`":         # flow mapping, block scalar, reserved
        return None
    else:
        return x(s[i:])         # plain scalar (and its comment)
    if r is None or not END.fullmatch(s, r[0]):
        return None
    return m.group() + r[1] + s[r[0]:]

def line(s):
    """One line without its line break; the new line or None when it is outside the subset."""
    if not s.strip() or s.lstrip().startswith("#"):
        return s
    if re.fullmatch(r"(---|\.\.\.)([ \t]+#.*)?[ \t]*", s):
        return s
    m = re.compile(r" *(-( +|$))*").match(s)
    j, item = m.end(), "-" in m.group()
    if j == len(s):
        return s
    if s[j] in "'\"":
        r = quoted(s, j)
        if r is None:
            return None
        colon = re.compile(r"[ \t]*:(?=[ \t]|$)").match(s, r[0])
        if colon:
            if r[1] != s[j:r[0]]:       # non-ASCII in a quoted key
                return None
            v = value(s, colon.end())
            return None if v is None else s[:colon.end()] + v
    else:
        key = PLAIN_KEY.match(s, j)
        if key:
            v = value(s, key.end())
            return None if v is None else s[:key.end()] + v
    if not item:
        return None
    v = value(s, j)
    return None if v is None else s[:j] + v

def convert(data):
    """(the copy's text, None) or (None, why there is no copy)."""
    try:
        text = data.decode("utf-8")
    except UnicodeDecodeError:
        return None, "it is not valid UTF-8"
    if text.startswith("\ufeff"):
        text = text[1:]
    if re.search("[\u0085\u2028\u2029\ufeff]|\r(?!\n)", text):
        return None, "it contains a YAML line break (U+0085, U+2028, U+2029, CR) or a byte order mark"
    lines = []
    for number, raw in enumerate(text.split("\n"), 1):
        cr = "\r" if raw.endswith("\r") else ""
        new = line(raw[:len(raw) - len(cr)])
        if new is None:
            return None, (f"line {number} is outside the YAML subset scan.sh rewrites (a flow mapping, a "
                          "block scalar, a multi-line value, or non-ASCII text in a quoted key or next to "
                          "an anchor, alias or tag)")
        lines.append(new + cr)
    text = "\n".join(lines)
    if text.encode("utf-8") == data:
        return None, "its non-ASCII text is in keys (route names) or comments, which a copy keeps as they are"
    return text, None

for i, name in enumerate(n for n in open(sys.argv[3], "rb").read().split(b"\0") if n):
    try:
        data = open(name, "rb").read()
    except OSError:
        continue
    if data.isascii():
        continue
    text, why = convert(data)
    if text is None:
        refused.write(name + b"\0" + why.encode() + b"\0")
        continue
    os.mkdir(os.path.join(copies, str(i)))
    copy = os.path.join(os.fsencode(copies), str(i).encode(), os.path.basename(name))
    open(copy, "wb").write(text.encode("utf-8"))
    out.write(copy + b"\0" + name + b"\0")
PY
ROUTING_COPIES=()
while IFS= read -r -d '' copy && IFS= read -r -d '' _; do ROUTING_COPIES+=("$copy"); done < "$MAP"

ARGS+=(--json-output="$JSON")

case "$FORMAT" in
  "") ;;
  sarif)       OUTPUT="${OUTPUT:-report.sarif}";             ARGS+=(--sarif-output="$OUTPUT") ;;
  gitlab-sast) OUTPUT="${OUTPUT:-gl-sast-report.json}";      ARGS+=(--gitlab-sast-output="$OUTPUT") ;;
  json)        OUTPUT="${OUTPUT:-report.json}" ;;   # copied from the gate's JSON below
  text) ;;
  *) die "--format must be sarif, gitlab-sast, json or text" ;;
esac

# The engine exits non-zero on its own findings only with --error; the gate below decides.
"$BIN" "${ARGS[@]}" ${EXCLUDES[@]+"${EXCLUDES[@]}"} "${SCAN[@]}" ${DRUPAL_PHP[@]+"${DRUPAL_PHP[@]}"} \
  ${ROUTING_COPIES[@]+"${ROUTING_COPIES[@]}"} >&2 || die "$ENGINE failed"
[ -s "$JSON" ] || die "$ENGINE wrote no result"

# Each routing copy against its original, in the JSON and in the SARIF / GitLab report. The
# original was not reached by the engine (.semgrepignore, --exclude, untracked) or parsed:
# the copy is dropped. Both failed: the original's error stands. Only the original failed:
# its error goes, the copy's findings are reported under the original's path, with the
# original's lines as snippet and a fingerprint that does not depend on the temporary path.
if [ -s "$MAP" ] || [ -s "$REFUSED" ]; then
  python3 -I - "$JSON" "$MAP" "$FORMAT" "$OUTPUT" "$REFUSED" <<'PY' || die "mapping the routing copies back failed"
import hashlib, json, os, sys, uuid
json_path, map_path, fmt, report = sys.argv[1:5]
raw = open(map_path, "rb").read().split(b"\0")
pairs = [(os.fsdecode(raw[i]), os.fsdecode(raw[i + 1])) for i in range(0, len(raw) - 1, 2)]
real = os.path.realpath
def load(path):
    with open(path, encoding="utf-8") as f:
        return json.load(f)
def save(path, data):
    with open(path, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False)
data = load(json_path)
errors = data.get("errors", [])
scanned = data.get("paths", {}).get("scanned", [])
spelling = {}   # the engine's own spelling of every file it reached
for p in scanned + [e["path"] for e in errors if e.get("path")]:
    spelling.setdefault(real(p), p)
def failed(path):
    return [e for e in errors if e.get("path") and real(e["path"]) == path]
copies = {real(c) for c, _ in pairs}
reached = {real(p) for p in scanned}
drop = set()      # real paths whose results and errors go
rescued = {}      # real copy path -> (copy as passed, original as the engine spells it, original as listed)
unparsed = []
for copy, original in pairs:
    orig = spelling.get(real(original))
    if orig is None or not failed(real(original)):
        drop.add(real(copy))
    elif real(copy) in reached and not failed(real(copy)):
        drop.add(real(original))
        rescued[real(copy)] = (copy, orig, original)
    else:
        # The copy failed too, or the engine did not report it as scanned: the original's
        # error stands.
        drop.add(real(copy))
        unparsed.append(orig)

def text_lines(path):
    return open(path, "rb").read().decode("utf-8", "replace").split("\n")
segments = {}
def segment(key, start, end):
    """The lines start..end of the copy and of the original."""
    copy, _, original = rescued[key]
    if key not in segments:
        segments[key] = (text_lines(copy), text_lines(original))
    c, o = segments[key]
    return "\n".join(c[start - 1:end]), "\n".join(o[start - 1:end])

fingerprints = {}
kept = []
for r in data.get("results", []):
    key = real(r["path"])
    if key in drop:
        continue
    if key in rescued:
        extra = r.setdefault("extra", {})
        copy_text, orig_text = segment(key, r["start"]["line"], r["end"]["line"])
        if extra.get("lines") == copy_text:
            extra["lines"] = orig_text
        fp = extra.get("fingerprint")
        if isinstance(fp, str) and fp != "requires login":
            suffix = fp[fp.rfind("_"):] if "_" in fp else ""
            new = hashlib.sha512("\0".join((r["check_id"], rescued[key][1], orig_text)).encode()).hexdigest() + suffix
            fingerprints[fp] = extra["fingerprint"] = new
    kept.append(r)
data["results"] = kept
dropped_messages = {e.get("message") for e in errors if e.get("path") and real(e["path"]) in drop}
data["errors"] = [e for e in errors if not (e.get("path") and real(e["path"]) in drop)]
if "scanned" in data.get("paths", {}):
    data["paths"]["scanned"] = [p for p in scanned if real(p) not in copies]

renames = [(copy, orig) for copy, orig, _ in rescued.values()]
def fix(value):
    """Every string: the copy's path becomes the original's, an old fingerprint the new one."""
    if isinstance(value, dict):
        return {k: fix(v) for k, v in value.items()}
    if isinstance(value, list):
        return [fix(v) for v in value]
    if isinstance(value, str):
        value = fingerprints.get(value, value)
        for copy, orig in renames:
            value = value.replace(copy, orig)
    return value

def uri_key(uri):
    return real(uri[len("file://"):] if uri.startswith("file://") else uri)

if pairs and fmt == "sarif" and os.path.exists(report):
    sarif = load(report)
    for run in sarif.get("runs", []):
        results = []
        for r in run.get("results", []):
            locations = [l.get("physicalLocation", {}) for l in r.get("locations", [])]
            keys = {uri_key(l.get("artifactLocation", {}).get("uri", "")) for l in locations}
            if keys & drop:
                continue
            for l in locations:
                key = uri_key(l.get("artifactLocation", {}).get("uri", ""))
                region = l.get("region", {})
                snippet = region.get("snippet", {})
                if key in rescued and "startLine" in region and "text" in snippet:
                    copy_text, orig_text = segment(key, region["startLine"], region.get("endLine", region["startLine"]))
                    if snippet["text"] == copy_text:
                        snippet["text"] = orig_text
            results.append(r)
        run["results"] = results
        for invocation in run.get("invocations", []):
            if "toolExecutionNotifications" in invocation:
                invocation["toolExecutionNotifications"] = [
                    n for n in invocation["toolExecutionNotifications"]
                    if n.get("message", {}).get("text") not in dropped_messages]
    save(report, fix(sarif))
elif pairs and fmt == "gitlab-sast" and os.path.exists(report):
    gitlab = load(report)
    gitlab["vulnerabilities"] = [v for v in gitlab.get("vulnerabilities", [])
                                 if real(v.get("location", {}).get("file", "")) not in drop]
    # The engine derives `cve` (PATH:HASH:RULE) and `id` from the temporary path; derive them from
    # the original's path and lines instead, so they stay the same from one scan to the next.
    for v in gitlab["vulnerabilities"]:
        location = v.get("location", {})
        key = real(location.get("file", ""))
        cve = v.get("cve")
        if key in rescued and isinstance(cve, str) and cve.count(":") >= 2:
            rest, _, rule = cve.rpartition(":")
            start = location.get("start_line", 1)
            _, orig_text = segment(key, start, location.get("end_line", start))
            digest = hashlib.sha256("\0".join((rescued[key][1], rule, orig_text)).encode()).hexdigest()
            v["cve"] = f"{rest.rpartition(':')[0]}:{digest}:{rule}"
            v["id"] = str(uuid.UUID(hashlib.md5(fix(v["cve"]).encode()).hexdigest()))
    save(report, fix(gitlab))
if pairs:
    save(json_path, fix(data))

if rescued:
    names = sorted(orig for _, orig, _ in rescued.values())
    print(f"note: {len(names)} routing file(s) analysed from a copy with ASCII values, because the "
          "engine's YAML parser rejects some non-ASCII characters; the syntax error it printed for "
          "them does not count: "
          + ", ".join(names[:10]) + (" ..." if len(names) > 10 else ""), file=sys.stderr)
raw = open(sys.argv[5], "rb").read().split(b"\0")
for i in range(0, len(raw) - 1, 2):
    orig = spelling.get(real(os.fsdecode(raw[i])))
    if orig is not None and failed(real(os.fsdecode(raw[i]))):
        print(f"note: {orig} did not parse and got no copy with ASCII values, because "
              f"{raw[i + 1].decode()}; the routing rules did not see it", file=sys.stderr)
for orig in unparsed:
    print(f"note: {orig} did not parse, nor did its copy with ASCII values (keys stay "
          "as they are, and a route name that starts with a non-ASCII letter fails too); the routing "
          "rules did not see it", file=sys.stderr)
PY
fi
[ "$FORMAT" = json ] && cp "$JSON" "$OUTPUT"

python3 -I - "$JSON" "$FAIL_ON" "$STRICT" "$KNOWN_PARTIAL" "$TIMEOUT" <<'PY'
import collections, json, re, sys
data = json.load(open(sys.argv[1]))
strict = sys.argv[3] == "1"
errors = data.get("errors", [])
fatal = [e for e in errors if e.get("level") == "error"]
partial = [e for e in errors if e.get("level") != "error"]
def kind(error):
    """The error type as one word: the engine reports it as a string or as [name, details]."""
    t = error.get("type")
    return str(t[0] if isinstance(t, list) and t else t)

known = set()
if sys.argv[4]:
    for number, line in enumerate(open(sys.argv[4]), 1):
        line = line.strip()
        if not line or line.startswith("#"):
            continue
        path, sep, wanted = (part.strip() for part in line.partition("::"))
        if not sep or not path or not wanted:
            print(f"scan.sh: {sys.argv[4]}:{number}: expected `PATH :: ERROR TYPE`", file=sys.stderr)
            sys.exit(2)
        known.add((path, wanted))
# An interfile run (--interfile) reports on its own analysis in warnings without a path: the files
# it left out of its call graph (Opengrep knows PHP by extension, so .module, .install, .inc, ...
# are never in it, and in that run the taint rules did not run on them; every other rule did, and
# a per-file scan covers them), and a rule whose search stopped at --interfile-depth. They are
# not parse problems: notes, and --strict does not fail on them. Only these two: another warning
# (a call graph that could not be built at all) stays a problem.
NOTES = ("absent from the interfile graph", "the interfile search stopped at depth")
interfile_notes = [e for e in partial
                   if not e.get("path") and any(n in str(e.get("message", "")) for n in NOTES)]
partial = [e for e in partial if e not in interfile_notes]
for e in interfile_notes:
    text = " ".join(str(e.get("message", "")).replace("SemgrepWarning:", "").split())
    text = re.sub(r"rule \S*?([^.\s]+):", r"rule \1:", text)   # the rule id without the path prefix
    if len(text) > 400:   # the engine lists every file left out of the graph: keep the log readable
        text = text[:400] + " ..."
    print(f"note: interfile: {text}", file=sys.stderr)
def timed_out(e):
    return "imeout" in kind(e)

# A timeout is never tolerated: the file was not analysed at all.
tolerated = [e for e in partial if (e.get("path"), kind(e)) in known and not timed_out(e)]
partial = [e for e in partial if e not in tolerated]
stale = sorted(known - {(e.get("path"), kind(e)) for e in tolerated})
scanned = data.get("paths", {}).get("scanned", [])
if not scanned:
    print("scan.sh: the engine reached no file; check the paths and .semgrepignore", file=sys.stderr)
    sys.exit(2)
for e in fatal:
    print(f"scan.sh: engine error: {e.get('type', '?')} {e.get('path', '')}", file=sys.stderr)
if tolerated:
    print(f"note: {len(tolerated)} known file(s) not fully analysed (listed in the known-partial file):", file=sys.stderr)
    for e in tolerated:
        print(f"  {e.get('path')} :: {kind(e)}", file=sys.stderr)
if stale:
    print("note: listed in the known-partial file but no longer a problem (remove them): "
          + ", ".join(f"{p} :: {t}" for p, t in stale), file=sys.stderr)
if partial:
    print(f"warning: {len(partial)} file(s) not fully analysed (parse problems)", file=sys.stderr)
    for e in partial[:10]:
        where = e.get("path") or " ".join(str(e.get("message", "?")).split())[:300]
        print(f"  {where} :: {kind(e)}", file=sys.stderr)
    slow = sorted({e.get("path") or "?" for e in partial if timed_out(e)})
    if slow:   # named here: the list above stops at 10 entries of any kind
        more = f" and {len(slow) - 3} more" if len(slow) > 3 else ""
        print(f"  (a rule ran longer than --timeout {sys.argv[5]} s on {', '.join(slow[:3])}{more}; "
              "a busy machine is slower, raise it with --timeout)", file=sys.stderr)
if fatal or (strict and partial):
    sys.exit(2)
# Both spellings of the severity scale; a severity this script does not know blocks like an
# error, so a rule with a new or mistyped severity cannot pass the gate unnoticed.
rank = {"INFO": 1, "LOW": 1, "WARNING": 2, "MEDIUM": 2, "ERROR": 3, "HIGH": 3, "CRITICAL": 3}
limit = {"error": 3, "warning": 2, "info": 1, "none": 99}[sys.argv[2]]
count = collections.Counter(r["extra"]["severity"] for r in data["results"])
print(f"findings: {count.get('ERROR', 0)} error, {count.get('WARNING', 0)} warning, {count.get('INFO', 0)} info")
blocking = [r for r in data["results"] if rank.get(r["extra"]["severity"], 3) >= limit]
for r in blocking[:30]:
    print(f"  {r['extra']['severity']:7} {r['path']}:{r['start']['line']}  {r['check_id'].split('.')[-1]}")
if len(blocking) > 30:
    print(f"  ... and {len(blocking) - 30} more")
sys.exit(1 if blocking else 0)
PY
