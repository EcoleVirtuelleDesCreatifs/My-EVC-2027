#!/bin/bash
# Connexion : plus de page 419. Sans argument : contrôle seul.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=4719d5e
M="app/Http/Middleware/SecurityHeaders.php resources/views/layouts/auth.blade.php bootstrap/app.php"; N=app/Support/SessionExpiree.php
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
[ ! -e "$N" ] || { echo "ARRET : $N existe déjà"; exit 1; }
echo "CONTROLE OK"
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-connexion-419-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N $M; do cp "$SRC/$f" "$f"; done   # la nouvelle classe d'abord, bootstrap en dernier
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
