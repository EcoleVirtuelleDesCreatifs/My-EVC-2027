#!/bin/bash
# XPaye réservé aux livres payants, au prix fixé par l'administration.
# Sans argument : contrôle seul. Aucune modification de la base de données.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=b95520f
M=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=M $BASE HEAD | grep -vE '^(README\.md|tests/|deploy/)')
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
echo "CONTROLE OK"; echo "MODIFIES :" $M
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-xpaye-livres-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
