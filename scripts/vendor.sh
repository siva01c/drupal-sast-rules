#!/usr/bin/env bash
# Copy the rules and the scan scripts into a project, at one exact version of this repository,
# so the project's CI needs no access to this repository.
#
#   scripts/vendor.sh PROJECT_DIR/.sast            copy, write VERSION and MANIFEST.sha256
#   scripts/vendor.sh --check [--expect-manifest SHA256] [--expect-commit SHA]
#                             [--against SOURCE_CHECKOUT] PROJECT_DIR/.sast
#                                                  verify the copy (manifest, no extra files, no symlinks,
#                                                  optionally its commit and its content against the source)
#
# Copied: rules/*.yml, scripts/scan.sh, scripts/install-opengrep.sh and this script (for --check). Not copied: fixtures and
# tests (they hold deliberately unsafe examples), CI templates, docs.
# VERSION holds the commit of this repository the copy was taken from; rules/ and scripts/ must
# be clean (no change and no untracked file), and only tracked files are copied, so the commit
# really describes the copy. To update a project, run the first form again from a newer
# checkout and commit the changes in the project.
# The first form replaces DIR. It refuses a directory that is neither empty nor an earlier
# copy, and it runs only from a checkout of this repository, not from a copy.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

# macOS has shasum, not sha256sum; both write and check the same manifest format.
if command -v sha256sum >/dev/null 2>&1; then SHA256SUM=(sha256sum)
elif command -v shasum >/dev/null 2>&1; then SHA256SUM=(shasum -a 256)
else echo "vendor.sh: neither sha256sum nor shasum found" >&2; exit 2
fi

if [ "${1:-}" = "--check" ]; then
  shift
  EXPECT=""; EXPECT_MANIFEST=""; AGAINST=""
  while [ "$#" -gt 1 ]; do
    case "$1" in
      --expect-commit) EXPECT="${2:?}"; shift 2 ;;
      --expect-manifest) EXPECT_MANIFEST="${2:?}"; shift 2 ;;
      --against) AGAINST="${2:?}"; shift 2 ;;
      *) echo "vendor.sh: unknown option $1" >&2; exit 2 ;;
    esac
  done
  DEST="${1:?usage: vendor.sh --check [--expect-manifest SHA256] [--expect-commit SHA] [--against SOURCE_CHECKOUT] DIR}"
  fail() { echo "vendor.sh: $*" >&2; exit 1; }
  [ ! -L "$DEST" ] && [ -d "$DEST" ] || fail "$DEST is not a plain directory"
  [ -f "$DEST/MANIFEST.sha256" ] || fail "$DEST/MANIFEST.sha256 is missing"
  # Only regular files: a symlink would let a listed path read another file.
  odd="$(find "$DEST" ! -type d ! -type f -print)"
  [ -z "$odd" ] || fail "not a regular file: $odd"
  # The manifest covers every file; an extra rule file would be scanned without being listed.
  extra="$(cd "$DEST" && find . -type f ! -name MANIFEST.sha256 | sed 's#^\./##' | sort | comm -13 <(sed 's/^[0-9a-f]*  //' MANIFEST.sha256 | sort) -)"
  [ -z "$extra" ] || fail "files not in the manifest: $extra"
  # Portable between GNU coreutils and BusyBox (the Semgrep image): no --strict or --quiet, the
  # line format is checked here instead.
  ! grep -qvE '^[0-9a-f]{64}  [^ ]' "$DEST/MANIFEST.sha256" || fail "$DEST/MANIFEST.sha256 has a malformed line"
  (cd "$DEST" && "${SHA256SUM[@]}" -c MANIFEST.sha256 >/dev/null 2>&1) || fail "$DEST differs from its manifest"
  COMMIT="$(sed -n 's/^commit: //p' "$DEST/VERSION")"
  [ -n "$COMMIT" ] || fail "$DEST/VERSION names no commit"
  # VERSION is a label written by whoever made the copy; it proves nothing by itself.
  [ -z "$EXPECT" ] || [ "$COMMIT" = "$EXPECT" ] || fail "the copy is from $COMMIT, expected $EXPECT"
  # The content pin: the hash of the manifest, which in turn fixes the hash of every file.
  if [ -n "$EXPECT_MANIFEST" ]; then
    actual="$("${SHA256SUM[@]}" "$DEST/MANIFEST.sha256" | cut -d' ' -f1)"
    [ "$actual" = "$EXPECT_MANIFEST" ] || fail "the manifest hash is $actual, expected $EXPECT_MANIFEST"
  fi
  if [ -n "$AGAINST" ]; then
    # Maintainers: compare the copy with the source repository at that commit. The expected
    # list of files comes from the source, not from the copy's manifest, every file of the copy
    # must be on it (plus the three files the copy adds itself), and each file's content is
    # compared byte for byte. The commit is the one the caller pins with --expect-commit.
    [ -n "$EXPECT" ] || fail "--against needs --expect-commit: the commit to compare with"
    [[ "$COMMIT" =~ ^[0-9a-f]{40}([0-9a-f]{24})?$ ]] || fail "VERSION does not hold a full commit id"
    tree="$(git -C "$AGAINST" ls-tree --name-only "$COMMIT" rules/)" || fail "commit $COMMIT is not in $AGAINST"
    rule_files="$(printf '%s\n' "$tree" | grep -E '^rules/[^/]+\.yml$')" || fail "no rule files at $COMMIT in $AGAINST"
    expected="$({ printf '%s\n' "$rule_files" scripts/scan.sh scripts/install-opengrep.sh scripts/vendor.sh \
                  README.md VERSION MANIFEST.sha256; } | sort)"
    actual_files="$(cd "$DEST" && find . -type f | sed 's#^\./##' | sort)"
    [ "$expected" = "$actual_files" ] || fail "the files of the copy differ from the source at $COMMIT"
    while read -r file; do
      case "$file" in README.md|VERSION|MANIFEST.sha256) continue ;; esac
      git -C "$AGAINST" show "$COMMIT:$file" | cmp -s - "$DEST/$file" || fail "$file differs from $COMMIT in $AGAINST"
    done <<< "$expected"
  fi
  # The manifest, VERSION and this script live in the copy, so a pull request can change them
  # together with the rules. This check finds accidental edits and a stale or half-updated
  # copy. --expect-manifest pins the content in the CI workflow, so a rule change has to change
  # two places, and the second one is in the workflow file: that is review-visible, not
  # tamper-proof. Require a code owner for `.sast/` and the workflow, and run --against from a
  # trusted checkout when a copy must be proven.
  echo "ok: $DEST matches $COMMIT"
  exit 0
fi

DEST="${1:?usage: vendor.sh DIR}"
fail() { echo "vendor.sh: $*" >&2; exit 1; }
# In a copy, HERE is a directory of the project: its commit would be the project's, not ours.
TOP="$(git -C "$HERE" rev-parse --show-toplevel 2>/dev/null)" || fail "$HERE is not a git checkout"
[ "$TOP" = "$(cd "$HERE" && pwd -P)" ] && [ ! -e "$HERE/VERSION" ] \
  || fail "run this from a checkout of drupal-sast-rules, not from a vendored copy"
[ -z "$(git -C "$HERE" status --porcelain -- rules scripts)" ] \
  || fail "uncommitted changes or untracked files in rules/ or scripts/"
COMMIT="$(git -C "$HERE" rev-parse HEAD)"

# DIR is replaced as a whole: only an empty directory or an earlier copy, never anything else.
if [ -e "$DEST" ] || [ -L "$DEST" ]; then
  [ -d "$DEST" ] && [ ! -L "$DEST" ] || fail "$DEST is not a plain directory"
  if [ -n "$(ls -A "$DEST")" ]; then
    grep -qx 'source: drupal-sast-rules' "$DEST/VERSION" 2>/dev/null \
      || fail "$DEST is not empty and not an earlier copy (no VERSION of drupal-sast-rules); not replacing it"
  fi
fi

rm -rf "${DEST:?}"
mkdir -p "$DEST/rules" "$DEST/scripts"
# Tracked rule files only: an ignored or forgotten file in rules/ is not part of the commit.
git -C "$HERE" ls-files rules | grep -E '^rules/[^/]+\.yml$' | while read -r file; do
  cp "$HERE/$file" "$DEST/rules/"
done
cp "$HERE/scripts/scan.sh" "$HERE/scripts/install-opengrep.sh" "$HERE/scripts/vendor.sh" "$DEST/scripts/"   # vendor.sh: CI runs its --check
cat > "$DEST/README.md" <<EOT
# .sast

A copy of the Drupal rules and scan scripts of drupal-sast-rules, taken at one exact commit
(see VERSION). Do not edit the files here: \`.sast/scripts/vendor.sh --check .sast\` (run
from the project root) fails when a file differs from the manifest or a file was added. To change a rule, change it in drupal-sast-rules and copy it again.
EOT
printf 'commit: %s\ndate: %s\nsource: drupal-sast-rules\n' "$COMMIT" "$(git -C "$HERE" show -s --format=%cI HEAD)" > "$DEST/VERSION"
(cd "$DEST" && find . -type f ! -name MANIFEST.sha256 | sed 's#^\./##' | sort | xargs "${SHA256SUM[@]}" > MANIFEST.sha256)
echo "copied $(wc -l < "$DEST/MANIFEST.sha256") files at $COMMIT into $DEST"
