#!/bin/bash
# E-convention : partie EVC automatique, signature et cachet. Sans argument : contrôle seul. Base inchangée.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=df70e6d
E='^(README\.md|tests/|deploy/)'; M=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=M $BASE HEAD | grep -vE "$E")
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in public/assets/app/img/signature.png public/assets/app/img/cachet.png; do [ -f "$f" ] || { echo "ARRET : $f absent"; exit 1; }; done
php -r 'exit(function_exists("imagecreatefrompng") ? 0 : 1);' || { echo "ARRET : extension GD absente"; exit 1; }
echo "CONTROLE OK"; echo "MODIFIES :" $M
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-e-convention-cachet-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
