#!/usr/bin/env bash
# Copy the rules and the scan scripts into a project, at one exact version of this repository,
# so the project's CI needs no access to this repository.
#
#   scripts/vendor.sh PROJECT_DIR/.sast            copy, write VERSION and MANIFEST.sha256
#   scripts/vendor.sh --check PROJECT_DIR/.sast    verify the copy against its manifest
#
# Copied: rules/*.yml, scripts/scan.sh, scripts/install-opengrep.sh and this script (for --check). Not copied: fixtures and
# tests (they hold deliberately unsafe examples), CI templates, docs.
# VERSION holds the commit of this repository the copy was taken from; the source tree must be
# clean and committed, so the commit really describes the copy. To update a project, run the
# first form again from a newer checkout and commit the changes in the project.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ "${1:-}" = "--check" ]; then
  DEST="${2:?usage: vendor.sh --check DIR}"
  [ -f "$DEST/MANIFEST.sha256" ] || { echo "vendor.sh: $DEST/MANIFEST.sha256 is missing" >&2; exit 2; }
  # The manifest covers every file; an extra rule file would be scanned without being listed.
  extra="$(cd "$DEST" && find . -type f ! -name MANIFEST.sha256 | sed 's#^\./##' | sort | comm -13 <(sed 's/^[0-9a-f]*  //' MANIFEST.sha256 | sort) -)"
  [ -z "$extra" ] || { echo "vendor.sh: files not in the manifest: $extra" >&2; exit 1; }
  (cd "$DEST" && sha256sum --quiet -c MANIFEST.sha256) || { echo "vendor.sh: $DEST differs from its manifest" >&2; exit 1; }
  echo "ok: $DEST matches $(sed -n 's/^commit: //p' "$DEST/VERSION")"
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
