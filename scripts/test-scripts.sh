#!/usr/bin/env bash
# Smoke tests for scan.sh, vendor.sh and install-opengrep.sh: the gate's exit codes, the guards
# of the copy and the pinned engine checksums.
# Needs an engine for scan.sh (OPENGREP_BIN, or .bin/opengrep from install-opengrep.sh).
#
#   scripts/test-scripts.sh
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
export OPENGREP_BIN="${OPENGREP_BIN:-$HERE/.bin/opengrep}"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

fails=0
expect() {  # expect CODE DESCRIPTION COMMAND...
  local want="$1" what="$2" got=0; shift 2
  "$@" >"$WORK/out" 2>&1 || got=$?
  if [ "$got" = "$want" ]; then echo "ok   $what"; else echo "FAIL $what: exit $got, expected $want"; sed 's/^/     /' "$WORK/out"; fails=$((fails + 1)); fi
}

# --- scan.sh: a project with one ERROR finding, one suppressed with a comment, one clean file
P="$WORK/project/web/modules/custom/demo"
mkdir -p "$P/src" "$WORK/clean/web/modules/custom/demo/src"
printf '<?php\nfunction demo_run($code) {\n  eval($code);\n}\n' > "$P/src/bad.php"
printf '<?php\nfunction demo_quiet($code) {\n  // nosemgrep\n  eval($code);\n}\n' > "$WORK/clean/web/modules/custom/demo/src/quiet.php"
printf '<?php\nfunction demo_ok() {\n  return 1;\n}\n' > "$WORK/clean/web/modules/custom/demo/src/ok.php"
scan() { (cd "$1" && shift && "$HERE/scripts/scan.sh" "$@"); }
expect 1 "scan.sh fails on an ERROR finding"              scan "$WORK/project" --strict web/modules/custom
expect 0 "scan.sh --fail-on none passes"                  scan "$WORK/project" --fail-on none web/modules/custom
expect 0 "scan.sh honours nosemgrep by default"           scan "$WORK/clean" --strict web/modules/custom
expect 1 "scan.sh --disable-nosem reports it"             scan "$WORK/clean" --strict --disable-nosem web/modules/custom
expect 2 "scan.sh stops when no path exists"              scan "$WORK/clean" web/nothing

# --- scan.sh: Drupal PHP files (.module, .install, ...) are scanned, an ignored one is not
D="$WORK/drupal"
mkdir -p "$D/web/modules/custom/demo/tests" "$D/web/modules/custom/clean"
printf '<?php\nfunction demo_run($code) {\n  eval($code);\n}\n' > "$D/web/modules/custom/demo/demo.module"
printf '<?php\nfunction clean_ok() {\n  return 1;\n}\n' > "$D/web/modules/custom/clean/clean.module"
cp "$D/web/modules/custom/demo/demo.module" "$D/web/modules/custom/demo/tests/fixture.module"
printf 'tests/\n' > "$D/.semgrepignore"
git -C "$D" init -q
git -C "$D" add -A   # in a checkout the engine and scan.sh look at tracked files only
expect 1 "scan.sh scans a .module file"                   scan "$D" --strict web/modules/custom
grep -q 'demo.module' "$WORK/out" && echo "ok   the finding names demo.module" \
  || { echo "FAIL the finding does not name demo.module"; fails=$((fails + 1)); }
! grep -qE 'ERROR +[^ ]*fixture\.module' "$WORK/out" && echo "ok   .semgrepignore still applies to .module files" \
  || { echo "FAIL tests/fixture.module was scanned despite .semgrepignore"; fails=$((fails + 1)); }
expect 0 "a clean .module file passes"                    scan "$D" --strict web/modules/custom/clean
# A negated pattern re-includes a file; a .gitignore rule does not hide one from the scan.
printf 'tests/\n*.module\n!demo.module\n' > "$D/.semgrepignore"
expect 1 "a !pattern in .semgrepignore re-includes a file" scan "$D" --strict web/modules/custom/demo
printf 'tests/\n' > "$D/.semgrepignore"
mkdir -p "$D/web/modules/custom/other"
cp "$D/web/modules/custom/demo/demo.module" "$D/web/modules/custom/other/other.module"
git -C "$D" add web/modules/custom/other
printf '*.module\n' > "$D/.gitignore"
expect 1 "a .gitignore rule does not hide a .module file" scan "$D" --strict web/modules/custom/other
rm "$D/.gitignore"
# An untracked file is not passed to the engine in a checkout (a clean CI checkout lacks it).
mkdir -p "$D/web/modules/custom/node_modules/x"
cp "$D/web/modules/custom/demo/demo.module" "$D/web/modules/custom/node_modules/x/x.module"
git -C "$D" add web/modules/custom/clean
# A tracked file named like an option is passed as a file, not as an option.
mkdir -p "$D/web/modules/custom/odd"
cp "$D/web/modules/custom/demo/demo.module" "$D/web/modules/custom/odd/real.module"
touch -- "$D/--exclude=*.module"
git -C "$D" add -- web/modules/custom/odd "--exclude=*.module"
cp "$D/web/modules/custom/demo/demo.module" "$D/--include=x.module"
git -C "$D" add -- "--include=x.module"
expect 1 "a file named like an option does not change the scan" scan "$D" --strict . 
rm -f -- "$D/--exclude=*.module" "$D/--include=x.module"; git -C "$D" rm -q --cached -- "--exclude=*.module" "--include=x.module"
expect 0 "an untracked .module file is not scanned in a checkout" scan "$D" --strict web/modules/custom/clean web/modules/custom/node_modules

# --- scan.sh --interfile: request input read in a controller reaches raw SQL in a service class
# in another file. Only the interfile run follows it; a .module file stays outside the call graph.
X="$WORK/interfile"
M="$X/web/modules/custom/demo"
mkdir -p "$M/src/Controller"
cat > "$M/src/Controller/DemoController.php" <<'PHP'
<?php

namespace Drupal\demo\Controller;

use Drupal\demo\Finder;
use Symfony\Component\HttpFoundation\Request;

class DemoController {

  public function __construct(protected Finder $finder) {}

  public function search(Request $request) {
    $name = $request->query->get('name');
    return $this->finder->lookup($name);
  }

}
PHP
cat > "$M/src/Finder.php" <<'PHP'
<?php

namespace Drupal\demo;

use Drupal\Core\Database\Connection;

class Finder {

  public function __construct(protected Connection $database) {}

  public function lookup($name) {
    return $this->database->query("SELECT nid FROM {node_field_data} WHERE title = '" . $name . "'")->fetchCol();
  }

}
PHP
printf '<?php\nfunction demo_ok() {\n  return 1;\n}\n' > "$M/demo.module"
git -C "$X" init -q
git -C "$X" add -A
expect 1 "scan.sh without --interfile (the concatenation rule fires)" scan "$X" --strict web/modules/custom
! grep -q 'Finder.php:12  drupal-sqli-from-request' "$WORK/out" && echo "ok   the per-file scan does not follow the controller into the service" \
  || { echo "FAIL the per-file scan reported the cross-file flow"; fails=$((fails + 1)); }
expect 1 "scan.sh --interfile reports the cross-file flow" scan "$X" --interfile --strict web/modules/custom
grep -q 'Finder.php:12  drupal-sqli-from-request' "$WORK/out" && echo "ok   the finding is the service's query, reached from the controller" \
  || { echo "FAIL --interfile did not follow the controller into the service"; fails=$((fails + 1)); }
grep -q 'note: interfile: .*absent from the interfile graph: web/modules/custom/demo/demo.module' "$WORK/out" \
  && echo "ok   a .module file outside the call graph is a note, not a parse problem" \
  || { echo "FAIL no note about the .module file outside the call graph"; fails=$((fails + 1)); }
expect 0 "scan.sh --interfile --fail-on none reports without failing" scan "$X" --interfile --fail-on none web/modules/custom
expect 1 "scan.sh --interfile-depth 0 stops before the service (not an engine error)" scan "$X" --interfile --interfile-depth 0 --strict web/modules/custom
! grep -q 'Finder.php:12  drupal-sqli-from-request' "$WORK/out" && grep -q 'note: interfile: rule drupal-sqli-from-request: the interfile search stopped at depth 0' "$WORK/out" \
  && echo "ok   --interfile-depth reaches the engine; the depth limit is a note" \
  || { echo "FAIL --interfile-depth 0 still followed the call, or the depth note is missing"; fails=$((fails + 1)); }
expect 2 "scan.sh --interfile refuses the Semgrep engine" scan "$X" --interfile --engine semgrep web/modules/custom
grep -q 'needs --engine opengrep' "$WORK/out" && echo "ok   the message names the engine" \
  || { echo "FAIL the refusal does not say why"; fails=$((fails + 1)); }
expect 2 "scan.sh --interfile-depth needs --interfile" scan "$X" --interfile-depth 2 web/modules/custom

# --- install-opengrep.sh: every pinned platform has an asset and a checksum (no download)
I="$HERE/scripts/install-opengrep.sh"
"$I" --list > "$WORK/pins"
for platform in Linux-x86_64 Linux-aarch64 Darwin-x86_64 Darwin-arm64; do
  awk -v p="$platform" '$1 == p && $2 ~ /^opengrep_/ && $3 ~ /^[0-9a-f]{64}$/ { found = 1 } END { exit !found }' "$WORK/pins" \
    && echo "ok   $platform is pinned with an asset and a SHA-256" \
    || { echo "FAIL $platform has no asset or no SHA-256 in install-opengrep.sh --list"; fails=$((fails + 1)); }
done
[ "$(awk '{print $3}' "$WORK/pins" | sort -u | wc -l)" = "$(wc -l < "$WORK/pins")" ] \
  && echo "ok   every pinned checksum is different" \
  || { echo "FAIL two platforms share a checksum"; fails=$((fails + 1)); }
expect 1 "install-opengrep.sh refuses an unpinned platform" env OPENGREP_PLATFORM=Linux-riscv64 "$I" "$WORK/og"
grep -q 'no Opengrep binary pinned for Linux-riscv64' "$WORK/out" && echo "ok   the message names the platform" \
  || { echo "FAIL the message does not name the platform"; fails=$((fails + 1)); }
expect 1 "install-opengrep.sh wants a checksum for another version" env -u OPENGREP_SHA256 OPENGREP_VERSION=v0.0.0 "$I" "$WORK/og"
[ ! -e "$WORK/og/opengrep" ] && echo "ok   nothing was downloaded" || { echo "FAIL a binary was left behind"; fails=$((fails + 1)); }

# --- vendor.sh
expect 0 "vendor.sh copies into a new directory"          "$HERE/scripts/vendor.sh" "$WORK/app/.sast"
expect 0 "vendor.sh --check accepts the copy"             "$HERE/scripts/vendor.sh" --check "$WORK/app/.sast"
expect 0 "vendor.sh replaces an earlier copy"             "$HERE/scripts/vendor.sh" "$WORK/app/.sast"
expect 0 "the copy checks itself"                         bash "$WORK/app/.sast/scripts/vendor.sh" --check "$WORK/app/.sast"
echo keep > "$WORK/app/keep.txt"
expect 1 "vendor.sh refuses a directory that is not a copy" "$HERE/scripts/vendor.sh" "$WORK/app"
[ -f "$WORK/app/keep.txt" ] && [ -d "$WORK/app/.sast" ] && echo "ok   the refused directory is untouched" || { echo "FAIL the refused directory was removed"; fails=$((fails + 1)); }
expect 1 "a copy refuses to make a copy"                  bash "$WORK/app/.sast/scripts/vendor.sh" "$WORK/second"
echo 'rules: []' > "$WORK/app/.sast/rules/extra.yml"
expect 1 "vendor.sh --check refuses an extra file"        "$HERE/scripts/vendor.sh" --check "$WORK/app/.sast"

[ "$fails" = 0 ] || { echo "$fails test(s) failed"; exit 1; }
echo "all script tests passed"
