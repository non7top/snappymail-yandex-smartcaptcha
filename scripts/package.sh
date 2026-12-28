#!/usr/bin/env bash
# Usage: package.sh <version>. Writes dist/yandex-smartcaptcha-<version>.tgz and dist/SHA256SUMS.
set -euo pipefail
version=${1:?version}
cd "$(dirname "$0")/.."

rm -rf dist
mkdir -p dist/yandex-smartcaptcha
cp yandex-smartcaptcha/index.php yandex-smartcaptcha/yandex-smartcaptcha.js LICENSE NOTICE dist/yandex-smartcaptcha/
# fixed order, owner and time, so the same commit gives the same bytes
tar -C dist --sort=name --owner=0 --group=0 --numeric-owner --mtime="@$(git log -1 --format=%ct)" \
    -cf - yandex-smartcaptcha | gzip -n > "dist/yandex-smartcaptcha-$version.tgz"
rm -rf dist/yandex-smartcaptcha
(cd dist && sha256sum ./*.tgz > SHA256SUMS)
