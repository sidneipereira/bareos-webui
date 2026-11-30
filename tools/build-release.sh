#!/bin/sh
# Builds dist/bareos-webui-wizard-<VERSION>.tar.gz (+ .sha256) from the committed tree.
# dist/ is versioned and keeps only the latest release: older tarballs are removed.
# Usage: sh tools/build-release.sh        (run from the repository root, clean tree)
set -eu
cd "$(dirname "$0")/.."
V=$(cat VERSION)
if [ -n "$(git status --porcelain)" ]; then
    echo "Uncommitted changes; commit them first." >&2
    exit 1
fi
command -v msgfmt >/dev/null && msgfmt --check -o /dev/null module/Wizard/language/pt_BR.po
mkdir -p dist
rm -f dist/bareos-webui-wizard-*.tar.gz dist/bareos-webui-wizard-*.tar.gz.sha256
OUT=dist/bareos-webui-wizard-$V.tar.gz
git archive --format=tar.gz --prefix="bareos-webui-wizard-$V/" -o "$OUT" HEAD
(cd dist && sha256sum "bareos-webui-wizard-$V.tar.gz" > "bareos-webui-wizard-$V.tar.gz.sha256")
echo "$OUT"
cat "$OUT.sha256"
echo "Now commit it: git add -A dist && git commit -m \"dist: $V\""
