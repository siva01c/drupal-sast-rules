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
    run semgrep --test --metrics=off rules/
    run sh -c "$TWIG_CHECK" sh semgrep scan --metrics=off
    ;;
  opengrep)
    # The same lookup as scripts/scan.sh.
    BIN="${OPENGREP_BIN:-$(command -v opengrep || true)}"; [ -x "${BIN:-}" ] || BIN=.bin/opengrep
    [ -x "$BIN" ] || { echo "opengrep binary not found (scripts/install-opengrep.sh .bin)" >&2; exit 2; }
    python3 scripts/check-taint-sources.py
    "$BIN" test rules/
    sh -c "$TWIG_CHECK" sh "$BIN" scan
    ;;
  *) echo "--engine must be semgrep or opengrep" >&2; exit 2 ;;
esac
