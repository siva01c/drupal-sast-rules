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
#   PATH...                     what to scan; default: web/modules/custom web/themes/custom
#                               (Drupal 10 recommended-project layout; DRUPAL_PATHS overrides)
#
# Environment: OPENGREP_BIN / SEMGREP_BIN point to the binary (default: on PATH, then ./.bin).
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

usage() { sed -n '2,19p' "$0" | sed 's/^# \{0,1\}//'; exit 2; }
die() { echo "scan.sh: $*" >&2; exit 2; }

while [ "$#" -gt 0 ]; do
  case "$1" in
    --engine) ENGINE="${2:?}"; shift 2 ;;
    --format) FORMAT="${2:?}"; shift 2 ;;
    --output) OUTPUT="${2:?}"; shift 2 ;;
    --fail-on) FAIL_ON="${2:?}"; shift 2 ;;
    --rules) RULES="${2:?}"; shift 2 ;;
    --exclude) EXCLUDES+=(--exclude "${2:?}"); shift 2 ;;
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

case "$ENGINE" in
  opengrep) BIN="${OPENGREP_BIN:-$(command -v opengrep || true)}"; [ -x "${BIN:-}" ] || BIN="./.bin/opengrep" ;;
  semgrep)  BIN="${SEMGREP_BIN:-$(command -v semgrep || true)}" ;;
  *) die "--engine must be opengrep or semgrep" ;;
esac
[ -x "${BIN:-}" ] || die "$ENGINE binary not found (opengrep: scripts/install-opengrep.sh)"

ARGS=(scan --config "$RULES")
[ "$ENGINE" = semgrep ] && ARGS+=(--metrics=off --disable-version-check)

# Existing paths only: a project without a theme directory is not an error.
SCAN=()
for p in "${PATHS[@]}"; do [ -e "$p" ] && SCAN+=("$p"); done
[ "${#SCAN[@]}" -gt 0 ] || die "none of the paths exist: ${PATHS[*]}"

JSON="$(mktemp)"
trap 'rm -f "$JSON"' EXIT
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
"$BIN" "${ARGS[@]}" ${EXCLUDES[@]+"${EXCLUDES[@]}"} "${SCAN[@]}" >&2 || die "$ENGINE failed"
[ -s "$JSON" ] || die "$ENGINE wrote no result"
[ "$FORMAT" = json ] && cp "$JSON" "$OUTPUT"

python3 - "$JSON" "$FAIL_ON" <<'PY'
import collections, json, sys
data = json.load(open(sys.argv[1]))
rank = {"INFO": 1, "WARNING": 2, "ERROR": 3}
limit = {"error": 3, "warning": 2, "info": 1, "none": 99}[sys.argv[2]]
count = collections.Counter(r["extra"]["severity"] for r in data["results"])
print(f"findings: {count.get('ERROR', 0)} error, {count.get('WARNING', 0)} warning, {count.get('INFO', 0)} info")
blocking = [r for r in data["results"] if rank.get(r["extra"]["severity"], 0) >= limit]
for r in blocking[:30]:
    print(f"  {r['extra']['severity']:7} {r['path']}:{r['start']['line']}  {r['check_id'].split('.')[-1]}")
if len(blocking) > 30:
    print(f"  ... and {len(blocking) - 30} more")
sys.exit(1 if blocking else 0)
PY
