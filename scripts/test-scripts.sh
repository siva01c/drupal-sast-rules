#!/usr/bin/env bash
# Smoke tests for scan.sh, vendor.sh and install-opengrep.sh: the gate's exit codes, the guards
# of the copy and the pinned engine checksums.
# Needs an engine for scan.sh (OPENGREP_BIN, or .bin/opengrep from install-opengrep.sh; with
# ENGINE=semgrep, semgrep on PATH or SEMGREP_BIN).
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

# --- scan.sh: the per-rule timeout is set, not left to the engine's 5 s (a busy runner)
REAL_BIN="$OPENGREP_BIN"
cat > "$WORK/record-engine" <<EOF
#!/usr/bin/env bash
printf '%s\n' "\$*" >> "$WORK/engine-args"
exec "$REAL_BIN" "\$@"
EOF
chmod +x "$WORK/record-engine"
timeout_arg() {  # timeout_arg EXPECTED DESCRIPTION [ENV=VALUE...] -- SCAN ARGS...
  local want="$1" what="$2"; shift 2
  local envs=(); while [ "$1" != -- ]; do envs+=("$1"); shift; done; shift
  rm -f "$WORK/engine-args"
  # The caller's own timeout and engine variables must not decide a case.
  (cd "$WORK/clean" && env -u SCAN_TIMEOUT -u OPENGREP_TIMEOUT -u SEMGREP_TIMEOUT ENGINE=opengrep \
    OPENGREP_BIN="$WORK/record-engine" SEMGREP_BIN="$WORK/record-engine" ${envs[@]+"${envs[@]}"} \
    "$HERE/scripts/scan.sh" "$@") >/dev/null 2>&1 || true
  if grep -q -- "--timeout $want " "$WORK/engine-args" 2>/dev/null; then echo "ok   $what"
  else echo "FAIL $what: engine called with: $(cat "$WORK/engine-args" 2>/dev/null)"; fails=$((fails + 1)); fi
}
timeout_arg 30 "scan.sh passes --timeout 30 by default"            -- web/modules/custom
timeout_arg 12 "scan.sh --timeout 12 reaches the engine"           -- --timeout 12 web/modules/custom
timeout_arg 9  "SCAN_TIMEOUT sets it"                              SCAN_TIMEOUT=9 -- web/modules/custom
timeout_arg 7  "OPENGREP_TIMEOUT still works without --timeout"    OPENGREP_TIMEOUT=7 -- web/modules/custom
timeout_arg 12 "--timeout wins over OPENGREP_TIMEOUT"              OPENGREP_TIMEOUT=7 -- --timeout 12 web/modules/custom
timeout_arg 8  "SEMGREP_TIMEOUT works with the Semgrep engine"     SEMGREP_TIMEOUT=8 -- --engine semgrep web/modules/custom
expect 2 "scan.sh --timeout refuses a value that is not whole seconds" scan "$WORK/clean" --timeout 2.5 web/modules/custom
grep -q -- '--timeout must be a whole number' "$WORK/out" && echo "ok   the refusal is about the timeout value" \
  || { echo "FAIL --timeout 2.5 stopped for another reason"; fails=$((fails + 1)); }
expect 2 "scan.sh refuses OPENGREP_TIMEOUT=30s" env -u SCAN_TIMEOUT ENGINE=opengrep OPENGREP_BIN="$WORK/record-engine" OPENGREP_TIMEOUT=30s bash -c 'cd "$1" && "$2/scripts/scan.sh" web/modules/custom' _ "$WORK/clean" "$HERE"
grep -q 'OPENGREP_TIMEOUT must be a whole number' "$WORK/out" && echo "ok   the refusal names the variable" \
  || { echo "FAIL the refusal does not name OPENGREP_TIMEOUT"; fails=$((fails + 1)); }
# A timeout still fails --strict, and the message names the limit that was used.
cat > "$WORK/timeout-engine" <<'EOF'
#!/usr/bin/env bash
for a in "$@"; do case "$a" in --json-output=*) out="${a#--json-output=}" ;; esac; done
printf '%s' '{"results": [], "errors": [{"type": "Timeout", "level": "warn", "path": "web/modules/custom/demo/src/ok.php"}], "paths": {"scanned": ["web/modules/custom/demo/src/ok.php"]}}' > "$out"
EOF
chmod +x "$WORK/timeout-engine"
expect 2 "a timeout still fails --strict" env ENGINE=opengrep OPENGREP_BIN="$WORK/timeout-engine" bash -c 'cd "$1" && "$2/scripts/scan.sh" --strict --timeout 11 web/modules/custom' _ "$WORK/clean" "$HERE"
grep -q 'longer than --timeout 11 s on web/modules/custom/demo/src/ok.php' "$WORK/out" && echo "ok   the timeout message names the limit" \
  || { echo "FAIL the timeout message does not name the limit"; fails=$((fails + 1)); }

# --- scan.sh: custom JavaScript is scanned, built files are not, PHP is not parsed as JavaScript
J="$WORK/js"
T="$J/web/themes/custom/demo"
mkdir -p "$T/js/build" "$T/dist" "$J/web/modules/custom/demo" "$J/web/modules/custom/build/js"
printf '(function (Drupal) {\n  Drupal.behaviors.demo = {\n    attach(context, settings) {\n      context.querySelector(".demo").innerHTML = settings.demo.title;\n    },\n  };\n})(Drupal);\n' > "$T/js/demo.js"
cp "$T/js/demo.js" "$T/js/demo.min.js"
cp "$T/js/demo.js" "$T/dist/demo.js"
cp "$T/js/demo.js" "$T/js/build/demo.js"
# A module that happens to be named `build`: hand-written code, scanned.
cp "$T/js/demo.js" "$J/web/modules/custom/build/js/own.js"
# PHP that is not JavaScript: a JavaScript rule applied to it would fail --strict with a parse error.
printf '<?php\n\nuse Drupal\\Core\\Form\\FormStateInterface;\n\nfunction demo_form_alter(array &$form, FormStateInterface $form_state) {\n  $form["#prefix"] = "<div>";\n}\n' > "$J/web/modules/custom/demo/demo.module"
cp "$HERE/.semgrepignore.example" "$J/.semgrepignore"
git -C "$J" init -q
git -C "$J" add -A
expect 0 "a JavaScript WARNING passes the default gate, PHP is not parsed as JavaScript" scan "$J" --strict web
expect 1 "scan.sh reports custom JavaScript"              scan "$J" --strict --fail-on warning web
grep -q 'themes/custom/demo/js/demo.js:4' "$WORK/out" && echo "ok   the finding names demo.js" \
  || { echo "FAIL the finding does not name demo.js"; fails=$((fails + 1)); }
! grep -qE 'demo\.min\.js|dist/demo\.js|js/build/demo\.js' "$WORK/out" && echo "ok   minified and built files are skipped" \
  || { echo "FAIL a minified or built file was scanned"; fails=$((fails + 1)); }
grep -q 'custom/build/js/own.js:4' "$WORK/out" && echo "ok   a directory named build is scanned" \
  || { echo "FAIL a module named build was skipped"; fails=$((fails + 1)); }

# --- scan.sh: routing files with non-ASCII text. The engine's YAML parser fails on `ř` in single
# quotes; scan.sh scans an ASCII copy and reports under the original path, in every output.
Y="$WORK/routing"
mkdir -p "$Y/web/modules/custom/demo" "$Y/web/modules/custom/plain" "$Y/web/modules/custom/broken" \
  "$Y/web/modules/custom/tests"
route() {  # route FILE TITLE [METHODS]: a public route, state-changing unless METHODS says otherwise
  printf "demo.overview:\n  path: '/demo/overview'\n  defaults:\n    _title: %s\n  requirements:\n    _access: 'TRUE'\n  methods: %s\n" \
    "$2" "${3:-[POST]}" > "$1"
}
route "$Y/web/modules/custom/demo/demo.routing.yml" "'Přehled článků'"
# Parses as it is (a plain value that starts with `Č`, which the parser accepts): its copy must
# not add a second finding.
route "$Y/web/modules/custom/plain/plain.routing.yml" "Č nebo Ř"
# A route name that starts with a non-ASCII letter and a space: keys stay as they are in the
# copy (as `? admin...` it would be a YAML complex key and lose the route).
mkdir -p "$Y/web/modules/custom/key"
printf "%s admin.overview:\n  path: '/admin/demo'\n  defaults:\n    _title: 'Přehled článků'\n  requirements:\n    _access: 'TRUE'\n" \
  "č" > "$Y/web/modules/custom/key/key.routing.yml"
# Two route names that differ only in a non-ASCII letter: both routes stay in the copy. A route
# name that starts with one does not parse either; names stay as they are, so the error stands.
mkdir -p "$Y/web/modules/custom/names" "$Y/web/modules/custom/anchor" "$Y/web/modules/custom/qkey"
{ route /dev/stdout "'Přehled článků'"; route /dev/stdout "'Přehled'"; } \
  | sed '1s/^demo.overview/demo.overview_č/; 8s/^demo.overview/demo.overview_ř/' > "$Y/web/modules/custom/names/names.routing.yml"
mkdir -p "$Y/web/modules/custom/lead"
route "$Y/web/modules/custom/lead/lead.routing.yml" "'Přehled článků'"
sed -i '1s/^demo/řx/' "$Y/web/modules/custom/lead/lead.routing.yml"
# A non-ASCII anchor or a quoted key with non-ASCII text: no copy, the parse error stands.
route "$Y/web/modules/custom/anchor/anchor.routing.yml" "'Přehled článků'"
sed -i '1s/^demo.overview:/demo.overview: \&čx/' "$Y/web/modules/custom/anchor/anchor.routing.yml"
route "$Y/web/modules/custom/qkey/qkey.routing.yml" "'Přehled článků'"
sed -i "1s/^demo.overview:/'čx.overview':/" "$Y/web/modules/custom/qkey/qkey.routing.yml"
# Broken YAML: neither the file nor its copy parses.
route "$Y/web/modules/custom/broken/broken.routing.yml" "'Přehled článků'" "[POST"
route "$Y/web/modules/custom/tests/ignored.routing.yml" "'Přehled článků'"
# U+2028 is a line break for YAML: replaced by a letter it would join two lines, so there is no copy.
mkdir -p "$Y/web/modules/custom/linesep"
route "$Y/web/modules/custom/linesep/linesep.routing.yml" "'Přehled$(printf '\342\200\250')článků'"
mkdir -p "$Y/web/modules/custom/clean"   # no finding: the scan reaches one file
printf "clean.page:\n  path: '/clean'\n  requirements:\n    _permission: 'access content'\n" > "$Y/web/modules/custom/clean/clean.routing.yml"
printf 'tests/\n' > "$Y/.semgrepignore"
git -C "$Y" init -q
git -C "$Y" add -A
DEMO=web/modules/custom/demo/demo.routing.yml
only_original() {  # only_original FILE: every mention of the routing file is its original path
  if grep -o '"[^"]*demo\.routing\.yml[^"]*"' "$1" | grep -qv "^\"$DEMO"; then
    echo "FAIL $(basename "$1") names demo.routing.yml under another path"; fails=$((fails + 1))
  elif grep -q "\"$DEMO\"" "$1"; then
    echo "ok   $(basename "$1") reports the original path only"
  else
    echo "FAIL $(basename "$1") does not name $DEMO"; fails=$((fails + 1))
  fi
}
expect 1 "a Czech routing file is scanned (--fail-on warning)" \
  scan "$Y" --strict --fail-on warning --format sarif --output "$WORK/routing.sarif" web/modules/custom/demo
grep -qE "WARNING +$DEMO:1 +drupal-route-public-state-changing" "$WORK/out" \
  && echo "ok   the finding names the original path" \
  || { echo "FAIL the finding does not name $DEMO"; fails=$((fails + 1)); }
only_original "$WORK/routing.sarif"
expect 0 "a Czech routing file passes --strict"           scan "$Y" --strict web/modules/custom/demo
expect 1 "the GitLab SAST report of a Czech routing file" \
  scan "$Y" --fail-on warning --format gitlab-sast --output "$WORK/routing.gl.json" web/modules/custom/demo
only_original "$WORK/routing.gl.json"
# Fingerprints, ids and `cve` come from the original, not from the temporary copy's path.
scan "$Y" --fail-on none --format sarif --output "$WORK/routing2.sarif" web/modules/custom/demo >/dev/null 2>&1
scan "$Y" --fail-on none --format gitlab-sast --output "$WORK/routing2.gl.json" web/modules/custom/demo >/dev/null 2>&1
python3 -I -c '
import json, sys
a, b, c, d = (json.load(open(f)) for f in sys.argv[1:5])
sys.exit(not (a["runs"][0]["results"] == b["runs"][0]["results"] and c["vulnerabilities"] == d["vulnerabilities"]))
' "$WORK/routing.sarif" "$WORK/routing2.sarif" "$WORK/routing.gl.json" "$WORK/routing2.gl.json" \
  && echo "ok   a second scan gives the same SARIF results and GitLab vulnerabilities" \
  || { echo "FAIL the reports change from one scan to the next"; fails=$((fails + 1)); }
expect 1 "the JSON report of a Czech routing file" \
  scan "$Y" --fail-on warning --format json --output "$WORK/routing.json" web/modules/custom/demo
only_original "$WORK/routing.json"
expect 1 "a routing file that parses as it is" \
  scan "$Y" --strict --fail-on warning --format json --output "$WORK/plain.json" web/modules/custom/plain
python3 -I -c 'import json, sys; d = json.load(open(sys.argv[1])); sys.exit(not (len(d["results"]) == 2 and not d["errors"]))' \
  "$WORK/plain.json" && echo "ok   each finding once, no error from the copy" \
  || { echo "FAIL duplicate findings or an error from the copy"; fails=$((fails + 1)); }
expect 1 "a route name with a non-ASCII letter and a space keeps its route" \
  scan "$Y" --strict web/modules/custom/key
grep -qE "ERROR +web/modules/custom/key/key.routing.yml:1 +drupal-route-public-access-on-admin-path" "$WORK/out" \
  && echo "ok   the /admin finding names the original path" \
  || { echo "FAIL the /admin route of key.routing.yml was not reported"; fails=$((fails + 1)); }
expect 1 "two route names that differ in a non-ASCII letter" \
  scan "$Y" --strict --fail-on warning --format json --output "$WORK/names.json" web/modules/custom/names
python3 -I -c '
import json, sys
d = json.load(open(sys.argv[1]))
lines = sorted(r["start"]["line"] for r in d["results"] if r["check_id"].endswith("drupal-route-public-state-changing"))
sys.exit(lines != [1, 8] or bool(d["errors"]))
' "$WORK/names.json" && echo "ok   both routes are reported" \
  || { echo "FAIL a route was lost in the copy"; fails=$((fails + 1)); }
noted() {  # noted FILE: the scan names FILE as not seen by the routing rules
  grep -q "note: $1 did not parse.*the routing rules did not see it" "$WORK/out" && echo "ok   the note names $(basename "$1")" \
    || { echo "FAIL no note that the routing rules did not see $1"; fails=$((fails + 1)); }
}
expect 2 "a route name that starts with a non-ASCII letter keeps its parse error" \
  scan "$Y" --strict --fail-on warning web/modules/custom/lead
noted web/modules/custom/lead/lead.routing.yml
expect 2 "no copy of a routing file with a non-ASCII anchor" \
  scan "$Y" --strict --fail-on warning web/modules/custom/anchor
noted web/modules/custom/anchor/anchor.routing.yml
expect 2 "no copy of a routing file with a non-ASCII quoted key" \
  scan "$Y" --strict --fail-on warning web/modules/custom/qkey
noted web/modules/custom/qkey/qkey.routing.yml
expect 2 "a routing file that does not parse even as a copy fails --strict" \
  scan "$Y" --strict --format json --output "$WORK/broken.json" web/modules/custom/broken
python3 -I -c 'import json, sys; d = json.load(open(sys.argv[1])); sys.exit([e.get("path") for e in d["errors"]] != [sys.argv[2]])' \
  "$WORK/broken.json" web/modules/custom/broken/broken.routing.yml && echo "ok   one error, under the original path" \
  || { echo "FAIL the error is missing, doubled or under another path"; fails=$((fails + 1)); }
expect 2 "no copy of a routing file with a YAML line break (U+2028)" \
  scan "$Y" --strict --format json --output "$WORK/linesep.json" web/modules/custom/linesep
python3 -I -c 'import json, sys; d = json.load(open(sys.argv[1])); sys.exit([e.get("path") for e in d["errors"]] != [sys.argv[2]] or bool(d["results"]))' \
  "$WORK/linesep.json" web/modules/custom/linesep/linesep.routing.yml && echo "ok   its error stands, under the original path" \
  || { echo "FAIL a copy was scanned, or the error is missing"; fails=$((fails + 1)); }
noted web/modules/custom/linesep/linesep.routing.yml
# A copy the engine does not report as scanned proves nothing: the original's error stands.
# This wrapper runs the engine without the copies (scan.sh creates them under TMPDIR).
mkdir -p "$WORK/tmp"
if [ "${ENGINE:-opengrep}" = semgrep ]; then REAL="${SEMGREP_BIN:-$(command -v semgrep)}"; else REAL="$OPENGREP_BIN"; fi
cat > "$WORK/skip-copies" <<EOF
#!/usr/bin/env bash
args=(); for a in "\$@"; do case "\$a" in "$WORK/tmp"/*) ;; *) args+=("\$a") ;; esac; done
exec "$REAL" "\${args[@]}"
EOF
chmod +x "$WORK/skip-copies"
TMPDIR="$WORK/tmp" OPENGREP_BIN="$WORK/skip-copies" SEMGREP_BIN="$WORK/skip-copies" \
  expect 2 "a copy the engine did not scan does not replace the original's error" \
  scan "$Y" --strict web/modules/custom/demo
grep -q 'routing rules did not see it' "$WORK/out" && echo "ok   the note names the file" \
  || { echo "FAIL no note about the file the routing rules did not see"; fails=$((fails + 1)); }
expect 0 "a Czech routing file in .semgrepignore is not scanned" \
  scan "$Y" --strict --fail-on warning web/modules/custom/tests web/modules/custom/clean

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
