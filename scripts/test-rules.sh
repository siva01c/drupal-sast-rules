#!/usr/bin/env bash
# Run the rule tests: `semgrep --test` over rules/ (PHP and routing fixtures) and the Twig
# fixture check. Uses a local `semgrep` when there is one, otherwise the pinned Docker image.
#
#   scripts/test-rules.sh
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

IMAGE="${SEMGREP_IMAGE:-semgrep/semgrep:1.182.1}"
if command -v semgrep >/dev/null 2>&1; then
  run() { "$@"; }
else
  run() { docker run --rm -v "$PWD:/src" -w /src "$IMAGE" "$@"; }
fi

run semgrep --test --metrics=off rules/
run sh -c 'semgrep scan --metrics=off --json -o /tmp/twig.json --config rules/drupal-twig.yml fixtures/twig >/dev/null 2>&1 \
  && python3 scripts/check-twig-fixture.py /tmp/twig.json'
