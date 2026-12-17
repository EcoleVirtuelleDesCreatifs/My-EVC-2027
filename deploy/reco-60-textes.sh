#!/bin/bash
# RECO 60 : éditeur dans toutes les zones de texte, et correction d'une perte de texte au nettoyage. Sans argument : contrôle seul. Base inchangée.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=9491f59
E='^(README\.md|tests/|deploy/)'; l() { git -C "$SRC" diff --no-renames --name-only --diff-filter=$1 $BASE HEAD | grep -vE "$E" || true; }
M=$(l M); N=$(l A); D=$(l D)
cd "$APP"
for f in $M $D; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
echo "CONTROLE OK"; echo "AJOUTS :" $N; echo "RETRAITS :" $D
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-reco60-textes-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M $D; echo "SAUVEGARDE OK : $S"
for f in $N $M; do cp "$SRC/$f" "$f"; done
for f in $D; do rm "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
