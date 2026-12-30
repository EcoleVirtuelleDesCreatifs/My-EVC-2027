#!/bin/bash
# Livres : prix public à deux fois le prix étudiant, et référencement Google (titres, fiche produit, liens internes, plan du site).
# Sans argument : contrôle seul. Ajoute des colonnes, ne supprime rien.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=30d17be
E='^(README\.md|database/seeders/|tests/|deploy/)'; l() { git -C "$SRC" diff --no-renames --name-only --diff-filter=$1 $BASE HEAD | grep -vE "$E" || true; }
M=$(l M); N=$(l A)
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
echo "CONTROLE OK"; echo "MODIFIES :" $M; echo "AJOUTS :" $N
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-livres-seo-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N; do mkdir -p "${f%/*}"; cp "$SRC/$f" "$f"; done
php artisan migrate --force --path=database/migrations/2026_12_30_100000_add_seo_to_resources.php
for f in $M; do cp "$SRC/$f" "$f"; done
if [ -f bootstrap/cache/routes-v7.php ]; then php artisan route:cache; fi
php artisan view:clear; php artisan view:cache
php artisan evc:livres-google
echo "INSTALLE"
