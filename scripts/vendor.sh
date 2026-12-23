#!/usr/bin/env bash
# Copy the rules and the scan scripts into a project, at one exact version of this repository,
# so the project's CI needs no access to this repository.
#
#   scripts/vendor.sh PROJECT_DIR/.sast            copy, write VERSION and MANIFEST.sha256
#   scripts/vendor.sh --check [--expect-commit SHA] [--against SOURCE_CHECKOUT] PROJECT_DIR/.sast
#                                                  verify the copy (manifest, no extra files, no symlinks,
#                                                  optionally its commit and its content against the source)
#
# Copied: rules/*.yml, scripts/scan.sh, scripts/install-opengrep.sh and this script (for --check). Not copied: fixtures and
# tests (they hold deliberately unsafe examples), CI templates, docs.
# VERSION holds the commit of this repository the copy was taken from; the source tree must be
# clean and committed, so the commit really describes the copy. To update a project, run the
# first form again from a newer checkout and commit the changes in the project.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ "${1:-}" = "--check" ]; then
  shift
  EXPECT=""; AGAINST=""
  while [ "$#" -gt 1 ]; do
    case "$1" in
      --expect-commit) EXPECT="${2:?}"; shift 2 ;;
      --against) AGAINST="${2:?}"; shift 2 ;;
      *) echo "vendor.sh: unknown option $1" >&2; exit 2 ;;
    esac
  done
  DEST="${1:?usage: vendor.sh --check [--expect-commit SHA] [--against SOURCE_CHECKOUT] DIR}"
  fail() { echo "vendor.sh: $*" >&2; exit 1; }
  [ ! -L "$DEST" ] && [ -d "$DEST" ] || fail "$DEST is not a plain directory"
  [ -f "$DEST/MANIFEST.sha256" ] || fail "$DEST/MANIFEST.sha256 is missing"
  # Only regular files: a symlink would let a listed path read another file.
  odd="$(find "$DEST" ! -type d ! -type f -print)"
  [ -z "$odd" ] || fail "not a regular file: $odd"
  # The manifest covers every file; an extra rule file would be scanned without being listed.
  extra="$(cd "$DEST" && find . -type f ! -name MANIFEST.sha256 | sed 's#^\./##' | sort | comm -13 <(sed 's/^[0-9a-f]*  //' MANIFEST.sha256 | sort) -)"
  [ -z "$extra" ] || fail "files not in the manifest: $extra"
  (cd "$DEST" && sha256sum --quiet --strict -c MANIFEST.sha256) || fail "$DEST differs from its manifest"
  COMMIT="$(sed -n 's/^commit: //p' "$DEST/VERSION")"
  [ -n "$COMMIT" ] || fail "$DEST/VERSION names no commit"
  [ -z "$EXPECT" ] || [ "$COMMIT" = "$EXPECT" ] || fail "the copy is from $COMMIT, expected $EXPECT"
  if [ -n "$AGAINST" ]; then
    # Maintainers: compare every file with the source repository at that commit. This is the
    # check that does not trust the copy's own manifest.
    while read -r _ file; do
      git -C "$AGAINST" show "$COMMIT:$file" | cmp -s - "$DEST/$file" || fail "$file differs from $COMMIT in $AGAINST"
    done < <(grep -vE ' (README.md|VERSION)$' "$DEST/MANIFEST.sha256")
  fi
  # The manifest and VERSION live in the copy, so a pull request can change them together with
  # the rules: this check finds accidental edits and a stale or half-updated copy. Pin the
  # expected commit in the CI workflow (--expect-commit) and require a code owner for `.sast/`
  # and the workflow to catch a deliberate change.
  echo "ok: $DEST matches $COMMIT"
  exit 0
fi

DEST="${1:?usage: vendor.sh DIR}"
git -C "$HERE" diff --quiet HEAD -- rules scripts || { echo "vendor.sh: uncommitted changes in rules/ or scripts/" >&2; exit 1; }
COMMIT="$(git -C "$HERE" rev-parse HEAD)"

rm -rf "${DEST:?}"
mkdir -p "$DEST/rules" "$DEST/scripts"
cp "$HERE"/rules/*.yml "$DEST/rules/"
cp "$HERE/scripts/scan.sh" "$HERE/scripts/install-opengrep.sh" "$HERE/scripts/vendor.sh" "$DEST/scripts/"   # vendor.sh: CI runs its --check
cat > "$DEST/README.md" <<EOT
# .sast

A copy of the Drupal rules and scan scripts of drupal-sast-rules, taken at one exact commit
(see VERSION). Do not edit the files here: \`.sast/scripts/vendor.sh --check .sast\` (run
from the project root) fails when a file differs from the manifest or a file was added. To change a rule, change it in drupal-sast-rules and copy it again.
EOT
printf 'commit: %s\ndate: %s\nsource: drupal-sast-rules\n' "$COMMIT" "$(git -C "$HERE" show -s --format=%cI HEAD)" > "$DEST/VERSION"
(cd "$DEST" && find . -type f ! -name MANIFEST.sha256 | sed 's#^\./##' | sort | xargs sha256sum > MANIFEST.sha256)
echo "copied $(wc -l < "$DEST/MANIFEST.sha256") files at $COMMIT into $DEST"
