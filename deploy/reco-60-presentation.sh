#!/bin/bash
# RECO 60 : l'entreprise se présente avec l'éditeur ; menu « Éditeur d'article » retiré. Sans argument : contrôle seul. Base inchangée.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=5dd93ff
E='^(README\.md|tests/|deploy/)'
M=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=M $BASE HEAD | grep -vE "$E"); N=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=A $BASE HEAD | grep -vE "$E")
[ -z "$(git -C "$SRC" diff --no-renames --name-only --diff-filter=D $BASE HEAD | grep -vE "$E" || true)" ] || { echo "ARRET : suppression imprévue"; exit 1; }
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
echo "CONTROLE OK"; echo "$M"; echo "AJOUTS :"; echo "$N"
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-reco60-presentation-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
