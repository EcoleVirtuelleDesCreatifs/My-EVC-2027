#!/bin/bash
# E-convention : signataires de la convention et de la fiche de notation. Sans argument : contrôle seul. Base inchangée.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=68d8fb9
E='^(README\.md|tests/|deploy/)'; M=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=M $BASE HEAD | grep -vE "$E")
[ -z "$(git -C "$SRC" diff --no-renames --name-only --diff-filter=AD $BASE HEAD | grep -vE "$E")" ] || { echo "ARRET : fichiers ajoutés ou retirés non prévus"; exit 1; }
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
echo "CONTROLE OK"; echo "MODIFIES :" $M
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-e-convention-signataires-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
