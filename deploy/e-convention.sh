#!/bin/bash
# E-convention de stage (déc. 2026). Sans argument : contrôle seul. Ajoute 3 tables (conventions, convention_files, convention_events), ne supprime rien.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=701995d
E='^(README\.md|tests/|deploy/)'; l() { git -C "$SRC" diff --no-renames --name-only --diff-filter=$1 $BASE HEAD | grep -vE "$E" || true; }
M=$(l M); N=$(l A)
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
echo "CONTROLE OK"; echo "MODIFIES :" $M; echo "AJOUTS :" $N
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-e-convention-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
# Les nouveaux fichiers et les tables d'abord : le code modifié en a besoin.
for f in $N; do mkdir -p "${f%/*}"; cp "$SRC/$f" "$f"; done
php artisan migrate --force --path=database/migrations/2026_12_29_010000_create_conventions_tables.php
for f in $M; do cp "$SRC/$f" "$f"; done
[ ! -e bootstrap/cache/routes-v7.php ] || php artisan route:cache
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
