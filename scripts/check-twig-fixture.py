#!/usr/bin/env python3
"""Check the Twig rules against fixtures/twig/*.twig.

`semgrep --test` cannot annotate Twig: its annotation comment would end in `#}`, which the
parser reads as part of the rule id. So a fixture line that must be reported ends with
`{# BAD #}`, and this script compares those lines with the findings of a scan.

    scan.json: output of `semgrep scan --json --config rules/drupal-twig.yml fixtures/twig`
"""
import json
import sys
from pathlib import Path

scan = json.loads(Path(sys.argv[1]).read_text())
reported = {}
for result in scan["results"]:
    reported.setdefault(Path(result["path"]).name, set()).add(result["start"]["line"])

failed = False
for fixture in sorted(Path("fixtures/twig").glob("*.twig")):
    lines = fixture.read_text().splitlines()
    expected = {number for number, line in enumerate(lines, 1) if line.rstrip().endswith("{# BAD #}")}
    got = reported.get(fixture.name, set())
    for number in sorted(expected - got):
        print(f"FAIL {fixture}:{number}: expected a finding, got none")
        failed = True
    for number in sorted(got - expected):
        print(f"FAIL {fixture}:{number}: unexpected finding")
        failed = True
    if not failed:
        print(f"ok   {fixture}: {len(expected)} expected findings, {len(got)} reported")
sys.exit(1 if failed else 0)
