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
#   PATH...                     what to scan; default: web/modules/custom web/themes/custom
#                               (Drupal 10 recommended-project layout; DRUPAL_PATHS overrides)
#
# Environment: OPENGREP_BIN / SEMGREP_BIN point to the binary (default: on PATH, then the
# .bin directory of this repository's checkout; CI sets OPENGREP_BIN explicitly).
# The engine never uploads code; Semgrep is started with --metrics=off, Opengrep has no
# telemetry option. Exit codes: 0 ok, 1 findings at or above --fail-on, 2 usage or engine error.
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

usage() { sed -n '2,37p' "$0" | sed 's/^# \{0,1\}//'; exit 2; }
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
  [[ "$INTERFILE_DEPTH" =~ ^-?[0-9]+$ ]] || die "--interfile-depth must be a whole number (-1: no limit)"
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

ARGS=(scan --config "$RULES")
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
LIST="$(mktemp)"; KEPT="$(mktemp)"
trap 'rm -f "$JSON" "$LIST" "$KEPT"' EXIT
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
"$BIN" "${ARGS[@]}" ${EXCLUDES[@]+"${EXCLUDES[@]}"} "${SCAN[@]}" ${DRUPAL_PHP[@]+"${DRUPAL_PHP[@]}"} >&2 \
  || die "$ENGINE failed"
[ -s "$JSON" ] || die "$ENGINE wrote no result"
[ "$FORMAT" = json ] && cp "$JSON" "$OUTPUT"

python3 -I - "$JSON" "$FAIL_ON" "$STRICT" "$KNOWN_PARTIAL" <<'PY'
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
    print(f"note: interfile: {text}", file=sys.stderr)
# A timeout is never tolerated: the file was not analysed at all.
tolerated = [e for e in partial if (e.get("path"), kind(e)) in known and "imeout" not in kind(e)]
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
