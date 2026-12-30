#!/bin/bash
# Bibliothèque : couvertures en image, description mise en forme, livres payants.
# Sans argument : contrôle seul. Ajoute 3 colonnes à resources et la table resource_purchases, ne supprime rien.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=10d3619
E='^(README\.md|tests/|deploy/)'; l() { git -C "$SRC" diff --no-renames --name-only --diff-filter=$1 $BASE HEAD | grep -vE "$E" || true; }
M=$(l M); N=$(l A)
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
php -r 'exit(function_exists("imagewebp") ? 0 : 1);' || { echo "ARRET : PHP ne sait pas créer d'image WebP"; exit 1; }
echo "CONTROLE OK"; echo "MODIFIES :" $M; echo "AJOUTS :" $N
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-bibliotheque-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N; do mkdir -p "${f%/*}"; cp "$SRC/$f" "$f"; done
php artisan migrate --force --path=database/migrations/2026_12_30_010000_add_cover_text_and_price_to_resources.php
for f in $M; do cp "$SRC/$f" "$f"; done
if [ -f bootstrap/cache/routes-v7.php ]; then php artisan route:cache; fi
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
