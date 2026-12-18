#!/bin/bash
# Corrections de l'audit SEO (déc. 2026). Sans argument : contrôle seul. Ajoute une colonne (news.seo_title), ne supprime rien.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=8c7f181
E='^(README\.md|tests/|deploy/)'; l() { git -C "$SRC" diff --no-renames --name-only --diff-filter=$1 $BASE HEAD | grep -vE "$E" || true; }
M=$(l M); N=$(l A)
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
echo "CONTROLE OK"; echo "MODIFIES :" $M; echo "AJOUTS :" $N; ls bootstrap/cache
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-audit-seo-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
# La colonne d'abord : le nouveau code en a besoin.
for f in $N; do cp "$SRC/$f" "$f"; done
php artisan migrate --force --path=database/migrations/2026_12_18_140000_add_seo_title_to_news.php
for f in $M; do cp "$SRC/$f" "$f"; done
[ ! -e bootstrap/cache/routes-v7.php ] || php artisan route:cache
php artisan view:clear; php artisan view:cache
php artisan evc:titres-google
php artisan evc:images --envois
echo "INSTALLE"
