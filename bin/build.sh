#!/bin/sh
# Build Calculate.Anything.alfredworkflow from the committed files
# with production dependencies only.
#
# Usage: bin/build.sh [output directory]
set -eu

ROOT=$(cd "$(dirname "$0")/.." && pwd)
OUT=${1:-$ROOT/dist}
mkdir -p "$OUT"
OUT=$(cd "$OUT" && pwd)
BUILD=$(mktemp -d)
trap 'rm -rf "$BUILD"' EXIT

cd "$ROOT"
git archive HEAD | tar -x -C "$BUILD"

cd "$BUILD"
composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader

# Files only needed for development
rm -rf .github bin tests assets/gifts .gitignore README.md README-ALFRED4.md \
    phpcs.xml phpmd.xml workflow.ini composer.lock
find . -name .DS_Store -delete

mkdir -p "$OUT"
rm -f "$OUT/Calculate.Anything.alfredworkflow"
zip -qr -X "$OUT/Calculate.Anything.alfredworkflow" .

echo "Built $OUT/Calculate.Anything.alfredworkflow"
