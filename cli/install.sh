#!/bin/sh
# Installs the confsafe CLI from a CONFSAFE server. Every server serves the
# binaries matching its own version under /cli/, so no other download source
# is needed. Usage (Linux or macOS, e.g. in a CI job):
#
#   curl -fsSL "$CONFSAFE_URL/cli/install.sh" | sh
#
# INSTALL_DIR (default /usr/local/bin) sets the target directory.
set -eu

: "${CONFSAFE_URL:?set CONFSAFE_URL to the CONFSAFE server, e.g. https://confsafe.example.com}"
INSTALL_DIR="${INSTALL_DIR:-/usr/local/bin}"

case "$(uname -s)" in
    Linux) os=linux ;;
    Darwin) os=darwin ;;
    *) echo "unsupported OS $(uname -s), download the binary from ${CONFSAFE_URL%/}/cli/ manually" >&2; exit 1 ;;
esac
case "$(uname -m)" in
    x86_64 | amd64) arch=amd64 ;;
    aarch64 | arm64) arch=arm64 ;;
    *) echo "unsupported architecture $(uname -m)" >&2; exit 1 ;;
esac

BIN="confsafe-${os}-${arch}"
BASE="${CONFSAFE_URL%/}/cli"

# curl, or busybox/GNU wget on minimal images
download() {
    if command -v curl >/dev/null 2>&1; then
        curl -fsSL -o "$2" "$1"
    elif command -v wget >/dev/null 2>&1; then
        wget -q -O "$2" "$1"
    else
        echo "curl or wget is required" >&2
        exit 1
    fi
}

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
cd "$TMP"

download "${BASE}/${BIN}" "$BIN"
download "${BASE}/SHA256SUMS" SHA256SUMS

# Check only our line: busybox sha256sum has no --ignore-missing, macOS may only have shasum
if command -v sha256sum >/dev/null 2>&1; then
    grep -E "[ *]${BIN}\$" SHA256SUMS | sha256sum -c -
else
    grep -E "[ *]${BIN}\$" SHA256SUMS | shasum -a 256 -c -
fi

mkdir -p "$INSTALL_DIR"
install -m 0755 "$BIN" "${INSTALL_DIR}/confsafe"
"${INSTALL_DIR}/confsafe" version
