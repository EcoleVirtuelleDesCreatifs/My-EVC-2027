#!/bin/bash
# « EVC en chiffres » : bilan depuis 2022, choix de la période (mois, 3 mois, 6 mois, année), années à compléter.
# Sans argument : contrôle seul. Aucune modification de la base de données.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=9fc7a23
E='^(README\.md|database/seeders/|tests/|deploy/)'; l() { git -C "$SRC" diff --no-renames --name-only --diff-filter=$1 $BASE HEAD | grep -vE "$E" || true; }
M=$(l M); N=$(l A)
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
echo "CONTROLE OK"; echo "MODIFIES :" $M; echo "AJOUTS :" $N
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-chiffres-periodes-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N; do mkdir -p "${f%/*}"; cp "$SRC/$f" "$f"; done
for f in $M; do cp "$SRC/$f" "$f"; done
[ ! -f bootstrap/cache/config.php ] || php artisan config:cache
[ ! -f bootstrap/cache/routes-v7.php ] || php artisan route:cache
php artisan cache:forget evc-en-chiffres; php artisan view:clear; php artisan view:cache
echo "INSTALLE"
