#!/bin/bash
# RECO 60 : l'administration modifie toute la fiche d'une entreprise. Sans argument : contrôle seul.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=d25a98c
M="app/Models/RecoCompany.php app/Livewire/Entreprise/Fiche.php app/Livewire/Gestion/RecoEntreprises.php resources/views/livewire/entreprise/fiche.blade.php resources/views/livewire/gestion/reco-entreprises.blade.php"; N=app/Livewire/Concerns/LogoEtDocuments.php
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
[ ! -e "$N" ] || { echo "ARRET : $N existe déjà"; exit 1; }
echo "CONTROLE OK"
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-reco60-edition-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
