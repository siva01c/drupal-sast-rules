#!/usr/bin/env python3
"""Check the Twig rules against fixtures/twig/*.twig.

`semgrep --test` cannot annotate Twig: its annotation comment would end in `#}`, which the
parser reads as part of the rule id. So a fixture line that must be reported ends with
`{# BAD: <rule-id> #}` (several rules: `{# BAD: <rule-id>, <rule-id> #}`), and this script
compares those lines and rule ids with the findings of a scan. Every other line must not be
reported by any rule.

    scan.json: output of `semgrep scan --json --config rules/drupal-twig.yml fixtures/twig`
"""
import json
import re
import sys
from pathlib import Path

MARKER = re.compile(r"\{# BAD: ([a-z0-9-]+(?:, [a-z0-9-]+)*) #\}\s*$")
# Anything that looks like a marker, so that a mistyped one fails instead of being ignored.
NEAR_MARKER = re.compile(r"\{#[-~]?\s*bad\b", re.IGNORECASE)

scan = json.loads(Path(sys.argv[1]).read_text())
reported = {}
for result in scan["results"]:
    rule = result["check_id"].rsplit(".", 1)[-1]   # the engine prefixes the rule file's path
    reported.setdefault(Path(result["path"]).name, set()).add((result["start"]["line"], rule))

failed = False
for fixture in sorted(Path("fixtures/twig").glob("*.twig")):
    expected = set()
    for number, line in enumerate(fixture.read_text().splitlines(), 1):
        if match := MARKER.search(line):
            expected.update((number, rule) for rule in match.group(1).split(", "))
        elif NEAR_MARKER.search(line):
            print(f"FAIL {fixture}:{number}: write the marker as `{{# BAD: <rule-id> #}}` "
                  "(several rules: `<rule-id>, <rule-id>`)")
            failed = True
    got = reported.get(fixture.name, set())
    for number, rule in sorted(expected - got):
        print(f"FAIL {fixture}:{number}: expected {rule}, not reported")
        failed = True
    for number, rule in sorted(got - expected):
        print(f"FAIL {fixture}:{number}: unexpected {rule}")
        failed = True
    if not failed:
        print(f"ok   {fixture}: {len(expected)} expected findings, {len(got)} reported")
sys.exit(1 if failed else 0)
