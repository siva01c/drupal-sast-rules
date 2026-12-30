# drupal-sast-rules

Static-analysis rules for Drupal 10, 11 and 12 custom code, for [Opengrep](https://github.com/opengrep/opengrep)
and Semgrep CE (the rule syntax is the same), with ready-to-copy CI jobs for GitHub Actions and
GitLab CI.

- **53 rules** for custom PHP, `*.routing.yml`, Twig and JavaScript: unsafe queries and output,
  request input reaching redirects, SQL, file paths, HTTP requests and HTMX scripts, missing CSRF and access
  checks on routes (in `*.routing.yml` and in `#[Route]` attributes, Drupal 11.4+), state-changing routes reached by GET, node listings that include unpublished content, upload validators that allow every extension or a dangerous one, access results without the user's cache context, weak randomness for secrets,
  disabled protections (the form token included), unsafe tags allowed through `Xss::filter()`, information disclosure and debug leftovers, DOM XSS from the
  URL, `drupalSettings` and AJAX responses in behaviors. Catalog with the reason, triage hints
  and source of each rule: [docs/rules.md](docs/rules.md).
- **Tested.** Every rule has fixtures with lines it must report (`ruleid:`) and lines it must
  not (`ok:`); `scripts/test-rules.sh` runs them, and CI runs them on both engines.
- **One scan command** for both engines and both CI systems: `scripts/scan.sh`.
- **Pinned.** The Opengrep binary is checked against a SHA-256 stored in the script before it
  runs; the Semgrep image is pinned by version.
- **Licence:** [MIT](LICENSE).

## Quick start

```bash
# 1. The engine: Opengrep (Linux and macOS, x86_64 and arm64; checksums pinned in the script) ...
scripts/install-opengrep.sh .bin
# ... or Semgrep CE: pipx install semgrep==1.182.1

# 2. Scan the custom code of a Drupal project (run from the project root)
/path/to/drupal-sast-rules/scripts/scan.sh --engine opengrep web/modules/custom web/themes/custom

# 3. With a report file for CI
scripts/scan.sh --format sarif       --output report.sarif        web/modules/custom   # GitHub
scripts/scan.sh --format gitlab-sast --output gl-sast-report.json web/modules/custom   # GitLab
```

`scripts/scan.sh --help` lists every option. Exit code 0 means no finding at or above
`--fail-on` (default `error`); 1 means findings; 2 is a usage or engine error. Findings of lower
severity are printed but do not fail the job, so the gate can be tightened later with
`--fail-on warning`.

Without Docker or a local engine, the same scan runs in a container:

```bash
docker run --rm -v "$PWD:/work" -v /path/to/drupal-sast-rules:/rules:ro -w /work \
  semgrep/semgrep:1.182.1 /rules/scripts/scan.sh --engine semgrep web/modules/custom
```

## CI/CD

| | File | What it does |
| --- | --- | --- |
| GitHub Actions | [ci/github/drupal-sast.yml](ci/github/drupal-sast.yml) | checks out the rules at a pinned ref, installs Opengrep, scans, uploads the SARIF report as an artifact and to code scanning; on the weekly schedule a second job adds a report-only [interfile](#interfile-analysis-opengrep-report-only) scan |
| GitLab CI | [ci/gitlab/drupal-sast.gitlab-ci.yml](ci/gitlab/drupal-sast.gitlab-ci.yml) | fetches the rules at a pinned ref, installs Opengrep, scans, publishes the GitLab SAST report; in scheduled pipelines a second job adds a report-only [interfile](#interfile-analysis-opengrep-report-only) scan |

Both fail the pipeline on an `ERROR` finding and, with `--strict`, when the engine could not fully analyse a file (a parse error or a timeout). They pass `--disable-nosem`, so a `nosemgrep` comment in the scanned code does not silence a finding (see [Limits](#limits) for what a pull request can still do). On a real project the first run may name a few files that never parse (some Drupal config YAML): list them in a known-partial file (`--known-partial`, [below](#parse-problems-that-cannot-be-fixed)), not in `.semgrepignore`. An ignored file is hidden from every rule for good; a listed one is still scanned, and the job fails again when its error changes. `scan.sh` run by hand does not fail on parse problems unless you pass `--strict`; it prints them. The jobs
fetch this public repository without a token; `DRUPAL_SAST_RULES_TOKEN` is needed only when
they point to a private copy of the rules (the files say how to create it). Pin `RULES_REF` to
a commit SHA: a rule update then reaches a project only when someone changes that line.

What the two reports give you depends on the platform: the SARIF upload shows findings in the
GitHub Security tab and on the pull request (a private repository needs GitHub Code Security
for this; the artifact works without it); the GitLab SAST report appears in the merge request
widget on the tiers of GitLab that have it, and is kept as an artifact on the others.

Start with custom code only (`web/modules/custom`, `web/themes/custom`): core, contrib and
`vendor/` are the Drupal security team's and Composer's business, and scanning them buries the
signal. Copy [.semgrepignore.example](.semgrepignore.example) to `.semgrepignore` in the project.
The JavaScript of those directories is scanned as well, with no extra option: the example skips
`node_modules/`, `dist/`, `js/build/` and `*.min.js`, where themes keep third-party and built code
that repeats the findings of its sources.

### Without network access to this repository: a vendored copy

When a CI runner cannot reach GitHub, or the project wants the rules pinned by content and
reviewed in its own repository, copy the rules into the project at one exact version. The CI
files then need two changes: drop the step that fetches the rules into `.sast` (the GitLab job
deletes `.sast` before it fetches) and run `.sast/scripts/...` directly. A runner without
network access also cannot run `install-opengrep.sh`, which downloads the engine from GitHub:
give it the engine some other way (an image with Opengrep or Semgrep, an internal mirror with
the same checksum).

```bash
scripts/vendor.sh /path/to/project/.sast            # copies rules/*.yml and the scripts
scripts/vendor.sh --check [--expect-commit SHA] [--against /path/to/drupal-sast-rules] /path/to/project/.sast
```

Run the scripts of a copy with `bash .sast/scripts/...`: a checkout that does not track file
modes (`core.fileMode=false`, common on Windows and WSL) stores them without the executable bit.

The first command replaces the target directory, so it accepts only a directory that does not
exist, is empty, or holds an earlier copy; it copies tracked files only and refuses to run
while `rules/` or `scripts/` have uncommitted or untracked files.

`.sast/VERSION` names the commit the copy was taken from and `.sast/MANIFEST.sha256` lists every
file. `--check` refuses a copy with a changed file, an extra file, a symlink, a different
manifest hash (`--expect-manifest`, the content pin) or a different commit label
(`--expect-commit`); the copy carries its own `vendor.sh`, so CI runs
`.sast/scripts/vendor.sh --check --expect-manifest <sha256> .sast` without access to this
repository. `sha256sum .sast/MANIFEST.sha256` (macOS: `shasum -a 256`) gives the value for the workflow.

What this does and does not prove: the manifest, VERSION and the script live in the copy, so a
pull request can change them together with the rules. The check finds accidental edits and a
half-updated copy, and it forces a rule change to touch the pinned hash in the workflow file,
which is easy to see in review. It is not tamper-proof against someone who may change both:
require a code owner for `.sast/` and the workflow. A maintainer can prove a copy with
`--check --expect-commit <sha> --against /path/to/drupal-sast-rules`, which takes the expected file list and the
contents from the source commit, not from the copy. Updating a project means copying again from
a newer commit and committing the difference.

### Parse problems that cannot be fixed

Parse problems that cannot be fixed (a YAML file the engine does not understand, a PHP construct
it only parses partly) are listed once in a file passed with `--known-partial FILE`, one
`PATH :: ERROR TYPE` per line (for example `src/A.php :: PartialParsing`; the scan prints the
type of every problem). With `--strict` a listed file is tolerated only with that error type;
every other file, another error type and every timeout fail the job, and the scan says when a
listed entry no longer needs to be there.
Prefer this to `.semgrepignore`, which removes the file from every rule. A `*.routing.yml` file
that fails because of non-ASCII text usually needs no entry: see [Limits](#limits).

## Rules, in short

| File | Language | Rules |
| --- | --- | --- |
| `rules/drupal-php.yml` | PHP | SQL built by concatenation, `#markup` and `Markup::create()` with variables, superglobals (`$_SERVER` included), static `\Drupal::` calls in DI classes, debug output |
| `rules/drupal-php-hardening.yml` | PHP | `accessCheck(FALSE)`, `unserialize()` without `allowed_classes`, exception messages in responses and messenger output, `t()` with built strings, disabled TLS verification, a number or a letters-and-digits value as the host of a URL (`'//' . (int) $ip`), `#token` set to FALSE on a form, shell commands and `eval()` with variables, `inline_template` from a variable, `Xss::filter()` / `#allowed_tags` lists with `script`, `style`, `iframe` and other unsafe tags, upload validators that allow every extension or a dangerous one (`svg`, `html`, `php`, ...), `AccessResult::allowedIf()` on the current user without its cache context, weak randomness (`mt_rand()`, `uniqid()`, ...) for tokens and passwords, HTTP requests to variable URLs and access checkers that always allow (audit) |
| `rules/drupal-php-taint.yml` | PHP, taint | request input, HTMX request headers and submitted form values to `TrustedRedirectResponse`, raw SQL (`having()`, join conditions and update `expression()` included), the operator of `condition()` / `havingCondition()` / `conditionAggregate()` and the function of aggregate entity queries, HTTP request URLs, `#markup` / `#prefix` / `#suffix` / `#children`, the text of `t()`, file paths, the HTMX attributes that run as JavaScript (`Htmx::on()`, `trigger()` filters, `confirm()`); the field of `condition()`, `havingCondition()`, `conditionAggregate()`, `aggregate()`, `isNull()`, `exists()` and their variants, the sort field of `orderBy()`, `sort()`, `sortAggregate()` and the columns of `fields()` / `addField()` (audit) |
| `rules/drupal-routing.yml` | `*.routing.yml` | route without an access requirement, POST/PUT/PATCH/DELETE without CSRF requirement, `_access: 'TRUE'` on `/admin` paths and on state-changing methods |
| `rules/drupal-routing-get.yml` | `*.routing.yml` | a controller route that accepts GET (no `methods:`, or GET / HEAD only), has a state-changing word (delete, publish, reset, ...) as a part of its path or name and no `_csrf_token` requirement |
| `rules/drupal-php-routes.yml` | PHP (route attributes) | the routing checks for routes declared with `#[Route(...)]` (Drupal 11.4+; Drupal's and Symfony's attribute, on methods, form classes and invokable controllers): no access requirement, POST/PUT/PATCH/DELETE without CSRF requirement (also with cookie `_auth`), `_access: 'TRUE'` on `/admin` paths and on state-changing methods |
| `rules/drupal-php-review.yml` | PHP | node entity queries with `accessCheck(TRUE)` and no condition that keeps published nodes only on that query (node access does not hide unpublished nodes when no module implements `hook_node_grants()`), node table selects with neither the `node_access` tag nor a published status condition (audit), the text of `t()`, `TranslatableMarkup`, `PluralTranslatableMarkup` and `formatPlural()` that is not a string literal (audit) |
| `rules/drupal-twig.yml` | Twig | the `raw` filter, `{% autoescape false %}`, the `t` / `trans` filter on a variable, `dump()` and other debug functions |
| `rules/drupal-js.yml` | JavaScript, taint | the URL, `window.name` and postMessage data (ERROR) or `drupalSettings`, a behavior's `settings` and AJAX responses (WARNING) written as HTML (`innerHTML`, jQuery `.html()` / `.append()` / `$('<...>')`, `Drupal.announce()`, `Drupal.Message#add()`); `eval()`, `new Function()` and string timers; `Drupal.t()` with text that is not a quoted string |

Where the patterns come from: the Drupal change records and documentation for the routing
CSRF requirement ([node/2133117](https://www.drupal.org/node/2133117)), `TrustedRedirectResponse`
([node/2023537](https://www.drupal.org/node/2023537)), the database API and the notes on
information disclosure in error messages, plus findings from reviewing real Drupal code. Each
rule lists its references.

## What to expect on a real project

These numbers were measured with the first version of the rules (the rules have changed since;
measure again on your own project). The rules were run on a Drupal 10 project: 374 files in its custom modules (HEAD, tests
included). Result: 84 findings, none of them ERROR (63 warnings, 21 info), after class-constant
table names were excluded from the concatenation rule. Opengrep and Semgrep reported exactly the
same 84 findings. The scan took 2 s with Opengrep and 7 s with Semgrep (single measurement).

The rules found the problems that an earlier audit of the same code had listed:
the state-changing routes without a CSRF requirement, the exception messages returned in JSON
responses, and a controller that fetches a URL from configuration without a guard. The rest is
what these rules are for and where they are noisy:

- `drupal-entity-query-access-check-disabled` (31 of 84): many services legitimately read
  without access checks. Keep it as a warning and review where the result reaches a user.
- `drupal-route-state-changing-without-csrf` (15): routes authenticated with a token in a
  header (a JWT, a key) are not CSRF-prone; declare them with `options: _auth: [...]` if the
  project uses Drupal's authentication providers, or keep a project copy of the rule that
  excludes them.
- `drupal-http-client-url-not-constant` (10, info) is an audit rule: add the project's own URL
  guard as a `pattern-not-inside` in a project copy to see only unguarded requests.

The JavaScript rules were measured on the custom modules and themes of two real Drupal 10
projects (15 files), on the contrib JavaScript of one of them (36 files) and, for a broader
look at false positives, on core's own JavaScript (205 files in `misc/`, modules and themes).
Custom code: 2 findings, both `drupal-js-dom-xss-from-settings` on markup that Drupal rendered
on the server and passed in `drupalSettings` (false positives of the kind the triage note
describes). Contrib: none. Core: 9, from values the server sets (translated strings, rendered
markup, a link from a JSON response) and two `Drupal.t()` calls with built text. No file failed
to parse, and Opengrep and Semgrep reported the same findings.

## Interfile analysis (Opengrep, report only)

The taint rules follow input inside one function. `scripts/scan.sh --interfile` also follows it
across methods and files: request input read in a controller and passed to a service is
followed into the service method, and a raw SQL query there is reported (at the query, with the
controller's line as the source). It runs Opengrep with `--enable-interfile`; seven of the eight
taint rules (all but the column-choice audit rule) carry `options.taint_interfile: true`, which takes effect only with that flag.
`--interfile-depth N` (or `INTERFILE_DEPTH`) sets how long a chain of calls is followed
(Opengrep's default is 3, `-1` removes the limit).

```bash
scripts/scan.sh --interfile --fail-on none --format sarif --output interfile.sarif web/modules/custom
```

- **Opengrep only.** Semgrep CE has no cross-file analysis: `--interfile --engine semgrep` stops
  with exit 2. Semgrep CE accepts the rule option and ignores it.
- **A report, not a gate.** The CI examples run it on the schedule only, with `--fail-on none`,
  and keep its report as a separate artifact. The pull request gate is unchanged.
- **Its findings are not comparable with the gate's.** It adds cross-file flows, and it drops
  the taint findings inside `.module`, `.install`, `.inc`, `.theme`, `.profile` and `.engine`
  files: Opengrep builds its call graph from the files it recognises as PHP by extension, so
  those files are not in it, and in an interfile run the taint rules do not run on them (every
  other rule does). `scan.sh` lists them in a `note: interfile:` line. The gate scans them per
  file as before, so run both.
- **What it can follow.** A call it can resolve: a method of an object whose class is known from
  a typed constructor parameter or property (`protected Finder $finder`), a static call
  (`Util::run($x)`), a function defined in a `.php` file. A service fetched by name
  (`\Drupal::service('my.finder')->find($x)`) is not resolved. A procedural hook in a
  `.module` file is outside the call graph; a hook class under `src/Hook/` (Drupal 11.1+) is
  in it.
- A rule whose search stopped at the depth limit, and the files outside the call graph, are
  printed as `note: interfile:` lines; they are not parse problems and `--strict` does not fail
  on them. A sink is reported only in the scanned paths: a flow into a class outside them (a
  contrib module) is not.
- Without `--interfile`, Opengrep prints one warning per scan that names the rules with the
  option ("interfile mode not enabled"). It changes nothing: those rules run per file, as
  before.

Measured on two real Drupal 10 projects (custom modules and themes; Opengrep 2.2.0, a 12-thread
machine, at least four runs of each): one with 29 `.php` files and 8 `.module`/`.install`/`.theme`
files, one with 126 and 25. The interfile scan took 2.5-5 s instead of 1.3-2.4 s, and 7-10 s
instead of 4-6 s; the peak memory was 0.35-0.5 GB in both modes, with no measurable difference.
It reported exactly the same findings as the per-file scan on both projects (16 and 47), none
added and none lost, at depths 1, 3, 5, 10 and unlimited: the interfile analysis found no
cross-file flow to one of the rules' sinks there, and none of their `.module` files had a taint
finding to lose. So the interfile run is cheap on code of this size, but it found nothing the
gate had not. Expect the cost to grow with the size of the call graph and the depth, and
measure your own project before scheduling it.

## Writing and testing rules

1. Put the rule in the file for its language, with `metadata.triage` (what to check before
   calling it a true positive), `metadata.cwe`, `metadata.owasp` and a reference.
2. Add fixtures next to it: `ruleid:` before every line that must be reported, `ok:` before
   those that must not. PHP fixtures live in `rules/<file>.php` (both engines also pick up
   `rules/<file>.<name>.php`), JavaScript fixtures in `rules/drupal-js.js`, routing fixtures in
   `rules/drupal-routing.test.yaml` (a routing rule file `rules/<name>.yml` has its fixture in `rules/<name>.test.yaml`; route attributes: `rules/drupal-php-routes.php`). Twig cannot use annotations; lines of
   `fixtures/twig/*.twig` that end with `{# BAD: <rule-id> #}` (ids separated by `, ` for
   several rules) must be reported by those rules, other lines by none (checked by
   `scripts/check-twig-fixture.py`).
3. `scripts/test-rules.sh` (local `semgrep` or the pinned Docker image), and the same fixtures
   on Opengrep: `scripts/test-rules.sh --engine opengrep`. Then regenerate the catalog:
   `python3 scripts/gen-rules-doc.py > docs/rules.md`. Each taint rule in
   `rules/drupal-php-taint.yml` carries its own copy of the sources and the shared sanitizers
   (YAML anchors do not survive a merge of rule files): change a source in every rule.
   `test-rules.sh` runs `scripts/check-taint-sources.py`, which fails when the copies differ
   beyond the differences it lists with their reason.
4. After a change to `scripts/scan.sh` or `scripts/vendor.sh`: `scripts/test-scripts.sh`
   (commit first; `vendor.sh` refuses an uncommitted tree).

Things that cost time here:

- A `FALSE` (upper case) in a PHP pattern does not parse; match it with
  `metavariable-regex: '(?i)^false$'`. `TRUE` does not parse on Semgrep either.
- An upper-case `TRUE` / `FALSE`, a `match` or a union type (`int|string`) anywhere in a PHP
  file changes Semgrep's results elsewhere in that file: with one of them added, Semgrep no
  longer reports the `"${term}"` fixture of `drupal-php-taint.php`, while Opengrep still does
  (Semgrep falls back to its tree-sitter PHP parser for such a file; see Limits). Most real Drupal
  files contain them, so
  `rules/drupal-php-taint.php` has none of them and `rules/drupal-php-taint.php8.php` holds
  fixtures written with them: a fixture in the wrong file can make an unrelated line fail.
- `metavariable-regex` is anchored at the start of the text: use `(?s).*\$.*` to find a
  variable anywhere in an expression.
- Do not name a fixture directory `tests/`: it is ignored by default.
- The engine knows a language only by file extension. Drupal's PHP in `.module`, `.install`,
  `.inc`, `.theme`, `.profile` and `.engine` files would be skipped without a word, so
  `scan.sh` passes those files explicitly (with `--scan-unknown-extensions`) and applies
  `.semgrepignore` to them itself. Call the engine directly and they are not scanned.
- Taint rules follow data inside one function. A value read in a controller and passed to a
  service is not followed into the service, except in an
  [interfile](#interfile-analysis-opengrep-report-only) scan on Opengrep.
- A static call written with the fully-qualified class name
  (`\Drupal\Component\Utility\Html::escape()`) is not matched by a pattern with the short name
  (`Html::escape(...)`): list both.
- A `try` with a `finally` block is not matched by a `try { ... } catch (...) { ... }` pattern.
- A rule for a language other than PHP needs `paths: include:` for its own extensions
  (`*.js`, `*.twig`, `*.routing.yml`). `scan.sh` passes the `.module` / `.inc` files with
  `--scan-unknown-extensions`, and the engine then parses them in every rule's language: a
  JavaScript rule without the limit reports parse errors on PHP, which fail `--strict`.
- In a JavaScript rule, a metavariable for a method or a receiver (`$EL.$METHOD(...)`,
  `$J.get(..., function ($D) {...})`) with a `metavariable-regex` matches every call: it made a
  taint rule about three times slower on a 2,500-line theme file, which then hit Semgrep's
  default 5 s timeout on a busy machine. Write the names out in a `pattern-either`.
- A PHP attribute cannot be written as `#[...]` in a pattern; it matches a call pattern,
  `$ATTR(...)` with named arguments. A fully-qualified name in a pattern
  (`\Drupal\Core\Routing\Attribute\Route(...)`) matches on Opengrep only: bind the name to a
  metavariable and check it with `metavariable-regex`.
- Semgrep 1.182.1 binds a double-quoted string to a metavariable as its first two characters
  (`"POST"` becomes `"P`), so a `metavariable-regex` on a string fails for double quotes on
  Semgrep. Use a literal (`'_auth'` matches both quote styles) or a string regex pattern
  (`"=~/(?i)^post$/"`).
- `--test` does not fail on a parse error (the engine recovers and keeps matching): check
  `errors` in the `--json` output of a scan of the fixtures.

## Limits

- The Twig rules are regular expressions, not a parser: they match the text wherever it stands, so
  a tag or filter inside a Twig comment or written as literal text (in a string or a
  `{% verbatim %}` block) is reported too, although it has no effect there. The exceptions: the `t` /
  `trans` rule skips `{# ... #}` comments (a `{#` inside a string or a `{% verbatim %}` block still
  opens one for it, except `{{#` and a `{#` right after a quote, so a real comment written
  right after a quote is not skipped), and the debug rule a call after `{#` on the same line. The `t` rule looks only at the text before the filter: a variable that holds a fixed string
  is reported, and so is a literal in parentheses or after another filter (`('Hi')|t`,
  `'Hi'|upper|t`); a double-quoted string that interpolates (`"Hi #{name}"|t`) is reported too,
  unless the interpolation holds a double quote. The debug rule sees a call inside `{{ ... }}` or `{% ... %}` on one line,
  skipping a line that starts with `*` (a doc comment) or has `{#` before the call; other
  commented-out calls are reported.
- The taint rules know request input by how it is read (`$request->query->get()`, `getString()`
  and `filter()` of the query, body and cookie bags, `$request->get()` (Drupal 10/11),
  `getPayload()` and `toArray()` of a request, the raw route parameters
  (`$request->attributes->get('_raw_variables')`), the HTMX headers of `HtmxRequestInfoTrait`
  (`$this->getHtmxTarget()`, ...), `$_GET`, client-controlled entries of `$_SERVER`,
  `$form_state->getValue()`, `getValues()` and `getUserInput()`, ...). `getInt()`, `getDigits()`,
  `getBoolean()`, `getEnum()` and a validating `filter()` (`FILTER_VALIDATE_INT`, ...) are not
  input; `getAlpha()` and `getAlnum()` (letters and digits only) are input only for the
  column-choice, SSRF and HTMX rules, where letters can name a column, a host or a function. A payload kept in a variable (`$payload = $request->getPayload()`) is
  followed; a bag kept in one (`$query = $request->query`) is not. A form state is recognised by its variable or property
  name (`$form_state`, `$formState`, `$this->formState`, `$subform_state`, also through
  `cleanValues()` and `getCompleteFormState()`): under another name its values are not
  followed. A controller argument
  filled from a route parameter (`/item/{slug}`) is input too, but nothing in the code marks
  it, and neither does `$request->attributes->get('slug')`, which is an upcast entity for
  `{node}`; the pattern rules (concatenated SQL, `#markup` with a variable) still see it.
- With `--engine semgrep`, a flow through `"${var}"` string interpolation is lost in any file
  that also contains an upper-case `TRUE` / `FALSE`, a `match` expression or a union type,
  which most Drupal files do: `"... WHERE a = '${term}'"` in `query()` is then not reported,
  without an error. Semgrep's primary PHP parser gives up on such a file and Semgrep falls
  back to its tree-sitter parser, which reads `${term}` as a variable variable
  (`__builtin__eval_var`) instead of `$term`, so the taint does not reach it. This is a
  Semgrep bug, reported upstream as semgrep/semgrep#5914. Opengrep is not affected, and
  `"{$var}"` and `"$var"` are followed on both engines (`"${var}"` is deprecated since PHP
  8.2). Scan with Opengrep (the CI default) or write `{$var}`.
- The HTMX rule recognises an `Htmx` object by the receiver's text (`new Htmx()`,
  `Htmx::createFromRenderArray()`, a name containing `htmx`) or a variable assigned from one in
  the same function; an `Htmx` object passed in under another name is not checked. A script
  string in a render array's `#attributes` (`'data-hx-on:click' => $value`) or in a Twig
  template is not covered. A `confirm()` message written in the call that starts with fixed
  text (`'Delete ' . $title`, `"Delete {$title}?"`) is not reported, as htmx 4 runs only a message
  that starts with `js:` or `javascript:` (case-sensitive, not trimmed); fixed text that
  could still grow into `js:` / `javascript:` (`'j'`, `'js'`, `'js:'`, `'jav...'` before the input) is still reported, and so is any message set with the `APPEND`
  modifier. The request methods (`get()`, `post()`, ..., `action()`) are not sinks: htmx 4
  runs a request URL that starts with `js:`, but a Drupal `Url` does not render as one
  (`Url::fromUri('js:...')` makes `toString()` throw, see the rule's comments). Input passed
  as a routed `Url`'s `base_url` option, which is written out as it is, is not followed.
- The JavaScript taint rules follow a value inside one function and the callbacks written in
  it. A value stored on an object in one behavior and read in another, or passed through a
  helper defined elsewhere, is not followed. jQuery's `.append()`, `.prepend()`, `.after()`,
  `.before()`, `.replaceWith()` and `.wrap*()` are recognised by their receiver (`$(...)`,
  `jQuery(...)`, a name that starts with `$`): on a jQuery object kept in a variable named
  otherwise they are not seen (the DOM's own methods of these names insert text and are safe).
  `$(...)` is reported for markup that starts with `<` (`$('<p>' + value)`), not for a
  variable, a property or a call (`$(hash)`, `$(settings.selector)`), which is nearly always a
  selector; markup kept in a variable is seen where `.html()` or `.append()` inserts it, not
  in `$(html)`. AJAX
  responses are recognised for `$.ajax`, `$.get`, `$.post`, `$.getJSON` and `fetch()`, not
  for `Drupal.ajax`, whose commands insert server-rendered markup by design.
  Known gaps: a value written to an element's `textContent`, `innerText` or `value` and read
  back from it (`input.value = hash; box.innerHTML = input.value`) is not followed, because
  such a write marks the element safe so that inserting the element itself is not reported.
  `postMessage` data is a source only in a handler written inline in `addEventListener` /
  `onmessage` (a named handler function is not checked), and any `if` that reads
  `event.origin` counts as a check, however weak. `Drupal.t()` with a variable bound to a
  constant string may pass as a literal on engines that propagate constants.
- A behavior of a few thousand lines in one function takes the JavaScript taint rules about
  2 s each on one core (Opengrep, a 2,500-line theme file). A rule that runs out of time
  leaves the file unanalysed, and `--strict` fails on it. The engines' own limit is 5 s per
  rule and file, which a shared CI runner under load can pass with a rule that takes under 1 s
  on a quiet machine, so `scan.sh` passes 30 s. `--timeout N` (whole seconds, `0` for no limit)
  or `SCAN_TIMEOUT` changes it; `OPENGREP_TIMEOUT` / `SEMGREP_TIMEOUT` still apply when neither
  is set. The failure message names the limit that was used. Splitting the file helps its
  readers too.
- The YAML parser of both engines (seen with Opengrep 2.2.0 and Semgrep 1.182.1) rejects some
  valid files with non-ASCII characters: Czech `ř š ť ů ž ň` in single quotes, `ě` in double
  quotes, a plain (unquoted) value or key that starts with `ř`, `ä` or `é`, others depending on
  their UTF-8 bytes. It reports `Other syntax error` and skips the whole file. `scan.sh`
  therefore also scans a temporary copy of each `*.routing.yml` file with non-ASCII bytes in
  which only values change: every non-ASCII character of a quoted or plain value, or of an item
  of a flow sequence, becomes `z`. Keys (route names), anchors, aliases, tags and comments stay
  as they are, so two routes never merge, and every line keeps its number. When the file itself
  does not parse and the engine scans the copy without an error, the copy's findings are
  reported under the original path (columns can differ; a message or metavariable that quotes a
  value shows `z`), and the syntax error no longer counts for `--strict`. In every other case
  the original's error stands. A file gets no copy when a line is outside a simple subset of
  YAML (`key: value`, `- item`, comments, quoted scalars and flow sequences on one line; no flow
  mappings, block scalars or multi-line values), when a quoted key or a line with an anchor,
  alias or tag holds non-ASCII text, when it is not valid UTF-8, or when it contains a character
  YAML reads as a line break (U+0085, U+2028, U+2029, a lone CR) or a byte order mark after the
  start. A route name that starts with such a character therefore stays a parse error. Other
  YAML files are not handled this way, and neither is a direct call of the engine.
- The route attribute rules (`drupal-php-routes.yml`) look at one `#[Route]` attribute at a
  time. On a controller, the attribute on the class sets a path prefix and default
  requirements, options and methods for the method routes: an access requirement, a CSRF
  requirement or an `_auth` without `cookie` there suppresses the methods' findings, but a
  `/admin` prefix, `methods:` or `_access: 'TRUE'` on the class is not combined with a method's
  attribute to raise one. Reading the class attribute needs the class body's braces to balance:
  a `{` or `}` alone in a string breaks it (a false positive, or a missed finding in a class
  that follows in the same file). A `;`, a `)]` or the word `function` in the class
  attribute's arguments, outside a string or a comment, can stop it being read.
  `requirements` and `options` are recognised by name or as the third and fourth argument;
  `methods` only by name.
  The attribute is recognised as `Route`, a namespaced `...\Route` or an alias ending in
  `Route` or `RouteAttribute`. A form class is recognised by `extends ...Form` / `...FormBase`
  or a `buildForm()` method. The rules report attributes in any directory, while Drupal reads
  them only from `src/Controller` and `src/Form`; a method inherited from a parent class is
  checked in the parent, without the child's class attribute.
- Semgrep 1.182.1 reports nothing inside PHP 8.4 property hook bodies (Opengrep 2.2.0 does),
  and parses only partly (`PartialParsing`, which `--strict` fails) asymmetric visibility on a
  promoted constructor parameter, PHP 8.5 `clone($object, [...])` and the `(void)` cast, and
  `readonly` before the visibility (`readonly protected`, used in Drupal 12 core). Opengrep
  2.2.0 parses all of them.
- `drupal-route-state-changing-without-csrf` looks at routes that list POST, PUT, PATCH or
  DELETE in `methods:`. A route without `methods:` (every method) or with GET / HEAD only is
  reported by `drupal-route-get-state-changing-without-csrf` only when a state-changing word
  (delete, publish, reset, ...) is a whole part of its path, or of its name after the module: a
  controller that changes state behind a neutral name is not found. Routes with a secret path
  parameter (`{hash}`, `{hashed_pass}`, `{token}`, `{signature}`), routes only for anonymous
  users and routes whose `_auth` lists neither `cookie` nor `basic_auth` are not reported.
  `_csrf_request_header_token` does not exempt a GET route, as Drupal does not check it for GET
  and HEAD; a route that lists GET next to POST and requires only that token is reported too.
- The node listing rules (`drupal-php-review.yml`) look for the published condition (`status`
  1, '1', TRUE or a `PUBLISHED` constant, `moderation_state` 'published') or the `node_access`
  tag on the query itself: in the chain that starts with it or on the variable it is assigned
  to. A condition added in a helper method, or through a condition group built on its own
  variable, is not seen (a false positive). The comparison operator is not read, and a
  condition on a variable assigned before the node query in the same function also counts (a
  missed finding). The node storage is recognised by `getStorage('node')` or a name containing
  `nodeStorage` / `node_storage`.
- The gate trusts two things in the scanned project. `.semgrepignore` decides which files are
  scanned, and a pull request can extend it. A `nosemgrep` comment silences one line unless the
  scan runs with `--disable-nosem` (the CI examples do). Put `.semgrepignore`, the CI file and a
  vendored `.sast/` under a code owner.
- Rules look at one project's custom code. They do not know your access model: expect to add
  `pattern-not-inside` entries or a `.semgrepignore` for what you have reviewed.
- Static analysis finds patterns. Logic errors (a check that exists but tests the wrong thing)
  need a review; an LLM-assisted audit is a reasonable complement before a release, not a
  replacement for these rules in CI.
- `scripts/install-opengrep.sh` pins the Linux and macOS binaries for x86_64 and arm64
  (`--list` shows them). On Windows, use the Semgrep engine or WSL.

## Contributing

This repository is public, and so are its rules, fixtures, documentation, commit messages,
pull requests and comments: keep examples generic, and put no project names, hosts, ports,
paths, tokens or issue-tracker references in them. A fixture shows a
pattern, not someone's code.

## Licence

[MIT](LICENSE). The PHP and routing rules in `rules/drupal-php.yml` and
`rules/drupal-routing.yml` started in the `security-tools` plugin of the same author; the rest
were written for this repository.
