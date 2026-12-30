#!/bin/bash
# Achat d’un livre : paiement en ligne seul quand XPaye est actif.
# Sans argument : contrôle seul. Aucune modification de la base de données.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=6086ad9
M=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=M $BASE HEAD | grep -vE '^(README\.md|tests/|deploy/)')
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
echo "CONTROLE OK"; echo "MODIFIES :" $M
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-xpaye-seul-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
