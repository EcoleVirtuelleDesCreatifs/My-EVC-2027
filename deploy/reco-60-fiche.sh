#!/bin/bash
# RECO 60 : fiche complète des entreprises pour l'administration. Sans argument : contrôle seul.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=967f31e
M="app/Livewire/Gestion/RecoEntreprises.php public/assets/app/css/myevc.css resources/views/livewire/gestion/reco-entreprises.blade.php"; N=resources/views/livewire/gestion/_reco-entreprise-fiche.blade.php
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
[ ! -e "$N" ] || { echo "ARRET : $N existe déjà"; exit 1; }
echo "CONTROLE OK"
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-reco60-fiche-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
