#!/usr/bin/env bash
# Download the Opengrep release binary for this platform and check it against the pinned SHA-256.
#
#   scripts/install-opengrep.sh [DEST_DIR]        default DEST_DIR: ./.bin
#   scripts/install-opengrep.sh --list            the pinned platforms, assets and checksums
#
# Pinned: v2.2.0 for Linux x86_64 and aarch64 and macOS x86_64 and arm64. Each hash is that
# of the release asset, and its Sigstore signature was verified against the release workflow
# identity of github.com/opengrep/opengrep (cosign verify-blob, certificate identity
# https://github.com/opengrep/opengrep/.github/workflows/rolling-release.yml@refs/heads/main):
# linux x86_64 on 2026-12-23, the others on 2026-12-28.
# To use another version set OPENGREP_VERSION and OPENGREP_SHA256 together; with cosign
# installed, the signature is checked too. OPENGREP_PLATFORM (`uname -s`-`uname -m`, for
# example Linux-aarch64) picks the binary of another platform.
set -euo pipefail

VERSION="${OPENGREP_VERSION:-v2.2.0}"

# PLATFORM ASSET SHA256 of v2.2.0, one line each.
PINNED="\
Linux-x86_64   opengrep_linux_x86      c5c4eaa125fb86348107e90faedee4fb8dfcd69b02eede3d035a7dd798e73a74
Linux-aarch64  opengrep_linux_aarch64  135a399a546e555f386dec49fd66ccd4a569245d0e304b0109974c98d97470ca
Darwin-x86_64  opengrep_osx_x86        764387bef0eab6ce0ce211c4e7c515530a772c1bd08c28e6863963bbe77035fc
Darwin-arm64   opengrep_osx_arm64      d7883ca87e3f6370cf3c86719ac478c688bbc91a6a959b52ed513b4e55f26618"

if [ "${1:-}" = "--list" ]; then
  echo "$PINNED"
  exit 0
fi

die() { echo "install-opengrep: $*" >&2; exit 1; }

PLATFORM="${OPENGREP_PLATFORM:-$(uname -s)-$(uname -m)}"
read -r _ ASSET SHA < <(echo "$PINNED" | awk -v p="$PLATFORM" '$1 == p') || true
[ -n "${ASSET:-}" ] || die "no Opengrep binary pinned for $PLATFORM (pinned: $(echo "$PINNED" | awk '{print $1}' | tr '\n' ' ')); use the semgrep engine there"

if [ -n "${OPENGREP_SHA256:-}" ]; then
  SHA256="$OPENGREP_SHA256"
elif [ "$VERSION" = "v2.2.0" ]; then
  SHA256="$SHA"
else
  die "no pinned checksum for $VERSION, set OPENGREP_SHA256"
fi

# The tools print lower case; a pasted OPENGREP_SHA256 may be in upper case.
SHA256="$(printf '%s' "$SHA256" | tr 'A-F' 'a-f')"

# macOS has shasum, not sha256sum. Looked up before the download: without either nothing can
# be checked.
if command -v sha256sum >/dev/null 2>&1; then HASH=(sha256sum)
elif command -v shasum >/dev/null 2>&1; then HASH=(shasum -a 256)
else die "neither sha256sum nor shasum found"
fi

DEST="${1:-.bin}"
BASE="https://github.com/opengrep/opengrep/releases/download/$VERSION"
mkdir -p "$DEST"
curl -fsSL -o "$DEST/opengrep" "$BASE/$ASSET"
GOT="$("${HASH[@]}" "$DEST/opengrep" | awk '{print $1}')"
if [ "$GOT" != "$SHA256" ]; then
  rm -f "$DEST/opengrep"
  die "checksum mismatch for $ASSET"
fi
echo "$DEST/opengrep: $ASSET, SHA-256 OK"

# The signature is checked before the binary becomes executable; a failed check removes it, so
# scan.sh cannot pick up a rejected binary from .bin.
if command -v cosign >/dev/null 2>&1; then
  if ! curl -fsSL -o "$DEST/opengrep.sig" "$BASE/$ASSET.sig" \
    || ! curl -fsSL -o "$DEST/opengrep.cert" "$BASE/$ASSET.cert" \
    || ! cosign verify-blob "$DEST/opengrep" --certificate "$DEST/opengrep.cert" --signature "$DEST/opengrep.sig" \
      --certificate-identity "https://github.com/opengrep/opengrep/.github/workflows/rolling-release.yml@refs/heads/main" \
      --certificate-oidc-issuer https://token.actions.githubusercontent.com; then
    rm -f "$DEST/opengrep" "$DEST/opengrep.sig" "$DEST/opengrep.cert"
    die "signature check failed for $ASSET"
  fi
fi
chmod +x "$DEST/opengrep"

# Only a binary built for this machine runs; one fetched for another platform is not started.
if [ "$PLATFORM" = "$(uname -s)-$(uname -m)" ]; then
  "$DEST/opengrep" --version
fi
