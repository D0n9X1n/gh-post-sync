#!/bin/bash
# Build ../gh-post-sync.zip with only the files WordPress needs.
# The zip holds a gh-post-sync/ folder, so WordPress installs it as gh-post-sync.
set -euo pipefail
cd "$(dirname "$0")"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/gh-post-sync/images"
cp -R gh-post-sync.php includes js LICENSE ReadMe.md ReadMe-zh-CN.md "$STAGE/gh-post-sync/"
cp images/gh-post-sync.png "$STAGE/gh-post-sync/images/"
( cd "$STAGE" && zip -qr package.zip gh-post-sync )
mv "$STAGE/package.zip" ../gh-post-sync.zip
echo "Wrote $(cd .. && pwd)/gh-post-sync.zip"
