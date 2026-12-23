#!/usr/bin/env bash
# Download the Opengrep release binary and check it against the pinned SHA-256.
#
#   scripts/install-opengrep.sh [DEST_DIR]        default DEST_DIR: ./.bin
#
# The pinned hash is that of the linux x86_64 binary of v2.2.0; its Sigstore signature was
# verified against the release workflow identity of github.com/opengrep/opengrep on
# 2026-12-23 (cosign verify-blob, certificate identity
# https://github.com/opengrep/opengrep/.github/workflows/rolling-release.yml@refs/heads/main).
# To use another version set OPENGREP_VERSION and OPENGREP_SHA256 together; with cosign
# installed, the signature is checked too.
set -euo pipefail

VERSION="${OPENGREP_VERSION:-v2.2.0}"
if [ -n "${OPENGREP_SHA256:-}" ]; then
  SHA256="$OPENGREP_SHA256"
elif [ "$VERSION" = "v2.2.0" ]; then
  SHA256="c5c4eaa125fb86348107e90faedee4fb8dfcd69b02eede3d035a7dd798e73a74"
else
  echo "install-opengrep: no pinned checksum for $VERSION, set OPENGREP_SHA256" >&2
  exit 1
fi

[ "$(uname -s)-$(uname -m)" = "Linux-x86_64" ] || {
  echo "install-opengrep: only Linux x86_64 is pinned; use the semgrep engine elsewhere" >&2
  exit 1
}

DEST="${1:-.bin}"
BASE="https://github.com/opengrep/opengrep/releases/download/$VERSION"
mkdir -p "$DEST"
curl -fsSL -o "$DEST/opengrep" "$BASE/opengrep_linux_x86"
echo "$SHA256  $DEST/opengrep" | sha256sum -c - || { rm -f "$DEST/opengrep"; echo "install-opengrep: checksum mismatch" >&2; exit 1; }
chmod +x "$DEST/opengrep"

if command -v cosign >/dev/null 2>&1; then
  curl -fsSL -o "$DEST/opengrep.sig" "$BASE/opengrep_linux_x86.sig"
  curl -fsSL -o "$DEST/opengrep.cert" "$BASE/opengrep_linux_x86.cert"
  cosign verify-blob "$DEST/opengrep" --certificate "$DEST/opengrep.cert" --signature "$DEST/opengrep.sig" \
    --certificate-identity "https://github.com/opengrep/opengrep/.github/workflows/rolling-release.yml@refs/heads/main" \
    --certificate-oidc-issuer https://token.actions.githubusercontent.com
fi
"$DEST/opengrep" --version
