#!/usr/bin/env python3
"""Check that the taint rules of a rule file share their sources and sanitizers.

Every taint rule in rules/drupal-php-taint.yml carries its own copy of the request-input
sources and of the shared sanitizers (entity loads, typed getters, ...): YAML anchors do not
survive a merge of rule files, so the lists are repeated on purpose. This script fails when
the copies drift apart, apart from the differences listed below with their reason (one of
them a known gap, not a choice).

- pattern-sources: every rule must list the same items, plus the EXTRA_SOURCES of that rule.
- pattern-sanitizers: an item listed by more than half of the rules is shared and must be in
  every rule, except where MISSING_SANITIZERS leaves it out. Items listed by fewer rules are
  the rules' own (Html::escape() for the XSS rule, basename() for paths, ...) and not checked.

Standard library only (the CI images have no PyYAML): the rule file is read as text. A rule
starts at `  - id:`, a list at `    pattern-sources:` / `    pattern-sanitizers:`, and each
item at the first `- ` line inside the list, with everything indented deeper belonging to it.
Comment lines and blank lines are ignored; nothing else is normalised.

    scripts/check-taint-sources.py [RULE_FILE]      default: rules/drupal-php-taint.yml
"""
import re
import sys
from collections import Counter
from pathlib import Path

# getAlpha() / getAlnum() return letters and digits only: not input for most rules (no quote,
# space, slash, dot or bracket), but enough to name a column, a host or a JavaScript function.
# So they are sources in these three rules and sanitizers in all others; a rule must not list
# them as both (Opengrep and Semgrep disagree on an expression that is both).
ALPHA_ALNUM_RULES = {
    "drupal-query-identifier-from-request",  # a column or a direction for orderBy() / fields
    "drupal-ssrf-from-request",              # a host name, `localhost`, `metadata`
    "drupal-htmx-js-from-request",           # a global function called by the script
}
ALPHA_ALNUM_SOURCES = [
    "pattern: $REQUEST->query->getAlpha(...)",
    "pattern: $REQUEST->query->getAlnum(...)",
    "pattern: $REQUEST->request->getAlpha(...)",
    "pattern: $REQUEST->request->getAlnum(...)",
    "pattern: $REQUEST->cookies->getAlpha(...)",
    "pattern: $REQUEST->cookies->getAlnum(...)",
]
ALPHA_ALNUM_SANITIZERS = [
    "pattern: $BAG->getAlpha(...)",
    "pattern: $BAG->getAlnum(...)",
]

# Source items (as written, without the leading `- `) -> the rules that list them.
EXTRA_SOURCES = {item: ALPHA_ALNUM_RULES for item in ALPHA_ALNUM_SOURCES}

# Shared sanitizer items -> the rules that leave them out on purpose.
MISSING_SANITIZERS = {item: ALPHA_ALNUM_RULES for item in ALPHA_ALNUM_SANITIZERS}
# The open-redirect rule cleans an integer cast only after fixed text that ends the host part
# ('/node/' . (int) $id): a bare cast, or one right after '//' or 'https://', can be the decimal
# form of an IPv4 address and so name another host.
for _item in ("pattern: (int) $X", "pattern: intval(...)"):
    MISSING_SANITIZERS[_item] = {"drupal-open-redirect-from-request"}

RULE = re.compile(r"^  - id:\s*(\S+)\s*$")
# A trailing comment after the key is allowed; any other spelling of these keys is an error
# (see LOOSE_LIST), so that a rule cannot drop out of the comparison unnoticed.
LIST = re.compile(r"^    (pattern-sources|pattern-sanitizers):\s*(?:#.*)?$")
LOOSE_LIST = re.compile(r"^\s*(pattern-sources|pattern-sanitizers)\s*:")


def indent(line):
    return len(line) - len(line.lstrip(" "))


def ignored(line):
    return not line.strip() or line.lstrip().startswith("#")


def parse(text):
    """{rule id: {list name: [item, ...]}} for every rule with a source list."""
    lines = text.split("\n")
    rules, rule, n = {}, None, 0
    while n < len(lines):
        line = lines[n]
        match = RULE.match(line)
        if match:
            rule = match.group(1)
            if rule in rules:
                raise SystemExit(f"line {n + 1}: rule {rule} appears twice")
            rules[rule] = {}
        match = LIST.match(line)
        if not match:
            if LOOSE_LIST.match(line) and not line.lstrip().startswith("#"):
                raise SystemExit(f"line {n + 1}: unexpected spelling of a list key: {line.strip()}")
            n += 1
            continue
        if rule is None:
            raise SystemExit(f"line {n + 1}: {match.group(1)} outside a rule")
        if match.group(1) in rules[rule]:
            raise SystemExit(f"line {n + 1}: {rule} has two {match.group(1)} lists")
        n += 1
        items, item_indent = [], None
        while n < len(lines) and (ignored(lines[n]) or indent(lines[n]) > 4):
            line = lines[n]
            n += 1
            if ignored(line):
                continue
            if item_indent is None:
                item_indent = indent(line)
            if indent(line) == item_indent and line.lstrip().startswith("- "):
                items.append([line[item_indent + 2:].rstrip()])
            elif indent(line) > item_indent and items:
                items[-1].append(line[item_indent:].rstrip())
            else:
                raise SystemExit(f"line {n}: unexpected line in {rule} {match.group(1)}: {line.strip()}")
        if not items:
            raise SystemExit(f"line {n}: empty {match.group(1)} in {rule}")
        rules[rule][match.group(1)] = ["\n".join(item) for item in items]
    return {rule: lists for rule, lists in rules.items() if "pattern-sources" in lists}


def first_line(item):
    head = item.split("\n", 1)[0]
    return head + (" ..." if "\n" in item else "")


def check(rules):
    errors = []
    if len(rules) < 2:
        return [f"found {len(rules)} rule(s) with pattern-sources, nothing to compare"]
    for rule, lists in rules.items():
        if "pattern-sanitizers" not in lists:
            errors.append(f"{rule}: no pattern-sanitizers list")
        for kind, items in lists.items():
            for item, count in Counter(items).items():
                if count > 1:
                    errors.append(f"{rule}: {kind} lists twice: {first_line(item)}")

    # Sources: the same base list everywhere, plus each rule's allowed extras.
    for item, owners in EXTRA_SOURCES.items():
        for rule in rules:
            has = item in rules[rule]["pattern-sources"]
            if rule in owners and not has:
                errors.append(f"{rule}: pattern-sources lacks an allowed extra source: {item}")
            if rule not in owners and has:
                errors.append(f"{rule}: pattern-sources lists {item}, allowed only in {', '.join(sorted(owners))}")
    bases = {rule: frozenset(i for i in lists["pattern-sources"] if i not in EXTRA_SOURCES)
             for rule, lists in rules.items()}
    reference, votes = Counter(bases.values()).most_common(1)[0]
    if votes * 2 <= len(rules):
        errors.append("pattern-sources: no list is shared by more than half of the rules")
    for rule, base in bases.items():
        for item in sorted(reference - base):
            errors.append(f"{rule}: pattern-sources lacks: {first_line(item)}")
        for item in sorted(base - reference):
            errors.append(f"{rule}: pattern-sources has an item the other rules lack: {first_line(item)}")

    # Sanitizers: what most rules list is shared.
    counts = Counter(i for lists in rules.values() for i in set(lists.get("pattern-sanitizers", [])))
    # Half or more: on a tie (an item changed in half of the rules) both forms count as shared,
    # so every rule must list both and the check fails instead of passing on neither.
    shared = {item for item, count in counts.items() if count * 2 >= len(rules)}
    for item in MISSING_SANITIZERS:
        if item not in shared:
            errors.append(f"MISSING_SANITIZERS lists {item}, which is not a shared sanitizer (any more)")
    for rule, lists in rules.items():
        sanitizers = set(lists.get("pattern-sanitizers", []))
        for item in sorted(shared):
            allowed_out = rule in MISSING_SANITIZERS.get(item, set())
            if item not in sanitizers and not allowed_out:
                errors.append(f"{rule}: pattern-sanitizers lacks the shared item: {first_line(item)}")
            if item in sanitizers and allowed_out:
                errors.append(f"{rule}: pattern-sanitizers lists {item}, which MISSING_SANITIZERS leaves out for it")
    return errors


def main():
    path = Path(sys.argv[1] if len(sys.argv) > 1 else "rules/drupal-php-taint.yml")
    rules = parse(path.read_text(encoding="utf-8"))
    errors = check(rules)
    for error in errors:
        print(f"{path}: {error}", file=sys.stderr)
    if errors:
        print(f"{path}: the repeated source / sanitizer lists differ ({len(errors)} problem(s));"
              " change every rule, or list an intended difference in scripts/check-taint-sources.py",
              file=sys.stderr)
        return 1
    print(f"{path}: {len(rules)} taint rules share their sources and sanitizers")
    return 0


if __name__ == "__main__":
    sys.exit(main())
