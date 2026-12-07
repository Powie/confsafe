#!/bin/sh
# Cross-compiles the confsafe CLI for all release targets into dist/
# and writes SHA-256 checksums. The version is compiled into the binaries,
# the file names stay the same so a server can serve stable URLs.
# Usage: ./build.sh [version]
set -eu

VERSION="${1:-dev}"
TARGETS="linux/amd64 linux/arm64 darwin/amd64 darwin/arm64 windows/amd64"

cd "$(dirname "$0")"
rm -rf dist
mkdir -p dist

for target in $TARGETS; do
    os="${target%/*}"
    arch="${target#*/}"
    ext=""
    [ "$os" = "windows" ] && ext=".exe"
    out="dist/confsafe-${os}-${arch}${ext}"

    echo "building $out"
    CGO_ENABLED=0 GOOS="$os" GOARCH="$arch" \
        go build -trimpath -ldflags "-s -w -X main.version=${VERSION}" -o "$out" ./cmd/confsafe
done

(cd dist && sha256sum confsafe-* > SHA256SUMS)
cat dist/SHA256SUMS
