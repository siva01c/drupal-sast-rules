#!/usr/bin/env bash
# Run the rule tests: the `ruleid:` / `ok:` fixtures over rules/ (PHP, JavaScript and routing),
# the Twig fixture check and the check that the taint rules' repeated source and sanitizer lists
# agree (scripts/check-taint-sources.py), on one engine. CI runs this for both engines.
#
#   scripts/test-rules.sh [--engine semgrep|opengrep]       default: semgrep
#
# semgrep: a local `semgrep` when there is one, otherwise the pinned Docker image.
# opengrep: OPENGREP_BIN, else on PATH, else .bin/opengrep from scripts/install-opengrep.sh.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

ENGINE=semgrep
case "${1:-}" in
  "") ;;
  --engine) ENGINE="${2:?--engine needs semgrep or opengrep}" ;;
  *) echo "usage: scripts/test-rules.sh [--engine semgrep|opengrep]" >&2; exit 2 ;;
esac

# The Twig fixture check, with the engine's scan command as arguments. A `sh` snippet, so that
# its temporary files are created where the engine runs (possibly inside the Docker container).
# A failed scan shows the engine's output and the JSON with its errors.
TWIG_CHECK='
json="$(mktemp)" && log="$(mktemp)" || exit 2
trap "rm -f \"\$json\" \"\$log\"" EXIT
"$@" --json -o "$json" --config rules/drupal-twig.yml fixtures/twig >"$log" 2>&1 \
  || { cat "$log" "$json" >&2; echo "Twig fixture scan failed" >&2; exit 1; }
python3 scripts/check-twig-fixture.py "$json"
'

case "$ENGINE" in
  semgrep)
    IMAGE="${SEMGREP_IMAGE:-semgrep/semgrep:1.182.1}"
    if command -v semgrep >/dev/null 2>&1; then
      run() { "$@"; }
    else
      run() { docker run --rm -v "$PWD:/src" -w /src "$IMAGE" "$@"; }
    fi
    run python3 scripts/check-taint-sources.py
    # A rule file that does not load is reported, but the run can still exit 0: fail it.
    OUT="$(mktemp)"
    run semgrep --test --metrics=off rules/ 2>&1 | tee "$OUT"
    status="${PIPESTATUS[0]}"
    if grep -qE 'produced errors|invalid configuration file' "$OUT"; then
      rm -f "$OUT"; echo "a rule file did not load (see above)" >&2; exit 1
    fi
    rm -f "$OUT"
    [ "$status" = 0 ] || exit "$status"
    run sh -c "$TWIG_CHECK" sh semgrep scan --metrics=off
    ;;
  opengrep)
    # The same lookup as scripts/scan.sh.
    BIN="${OPENGREP_BIN:-$(command -v opengrep || true)}"; [ -x "${BIN:-}" ] || BIN=.bin/opengrep
    [ -x "$BIN" ] || { echo "opengrep binary not found (scripts/install-opengrep.sh .bin)" >&2; exit 2; }
    python3 scripts/check-taint-sources.py
    # Opengrep skips a rule file it cannot load with a warning and still exits 0, so the tests
    # of every other file pass; a rule file that does not load must fail the run.
    OUT="$(mktemp)"
    "$BIN" test rules/ 2>&1 | tee "$OUT"
    status="${PIPESTATUS[0]}"
    if grep -qE 'could not load rules/|produced errors' "$OUT"; then
      rm -f "$OUT"; echo "a rule file did not load (see above)" >&2; exit 1
    fi
    rm -f "$OUT"
    [ "$status" = 0 ] || exit "$status"
    sh -c "$TWIG_CHECK" sh "$BIN" scan
    ;;
  *) echo "--engine must be semgrep or opengrep" >&2; exit 2 ;;
esac
