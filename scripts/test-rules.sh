#!/usr/bin/env bash
# Run the rule tests: the `ruleid:` / `ok:` fixtures over rules/ (PHP and routing) and the Twig
# fixture check, on one engine. CI runs this for both engines.
#
#   scripts/test-rules.sh [--engine semgrep|opengrep]       default: semgrep
#
# semgrep: a local `semgrep` when there is one, otherwise the pinned Docker image.
# opengrep: OPENGREP_BIN, or .bin/opengrep from scripts/install-opengrep.sh.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

ENGINE=semgrep
case "${1:-}" in
  "") ;;
  --engine) ENGINE="${2:?--engine needs semgrep or opengrep}" ;;
  *) echo "usage: scripts/test-rules.sh [--engine semgrep|opengrep]" >&2; exit 2 ;;
esac

case "$ENGINE" in
  semgrep)
    IMAGE="${SEMGREP_IMAGE:-semgrep/semgrep:1.182.1}"
    if command -v semgrep >/dev/null 2>&1; then
      run() { "$@"; }
    else
      run() { docker run --rm -v "$PWD:/src" -w /src "$IMAGE" "$@"; }
    fi
    run semgrep --test --metrics=off rules/
    run sh -c 'semgrep scan --metrics=off --json -o /tmp/twig.json --config rules/drupal-twig.yml fixtures/twig >/dev/null 2>&1 \
      && python3 scripts/check-twig-fixture.py /tmp/twig.json'
    ;;
  opengrep)
    BIN="${OPENGREP_BIN:-.bin/opengrep}"
    [ -x "$BIN" ] || { echo "opengrep not found at $BIN (scripts/install-opengrep.sh .bin)" >&2; exit 2; }
    TWIG_JSON="$(mktemp)"
    trap 'rm -f "$TWIG_JSON"' EXIT
    "$BIN" test rules/
    "$BIN" scan --json -o "$TWIG_JSON" --config rules/drupal-twig.yml fixtures/twig >/dev/null 2>&1
    python3 scripts/check-twig-fixture.py "$TWIG_JSON"
    ;;
  *) echo "--engine must be semgrep or opengrep" >&2; exit 2 ;;
esac
