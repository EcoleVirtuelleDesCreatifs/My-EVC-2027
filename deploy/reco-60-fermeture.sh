#!/bin/bash
# RECO 60 fermé aux étudiants sans entreprise attribuée. Sans argument : contrôle seul.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=41c86ac
F="app/Models/RecoProject.php app/Livewire/Etudiant/Reco.php resources/views/livewire/etudiant/reco.blade.php app/Support/Menu.php"
cd "$APP"
for f in $F; do
  attendu=$(git -C "$SRC" rev-parse "$BASE:$f")
  [ "$f" = app/Support/Menu.php ] && attendu=df719112c8605107aaeb8d5f23965f24ece17759
  [ "$(git hash-object "$f")" = "$attendu" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }
done
echo "CONTROLE OK"
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-reco60-fermeture-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $F; echo "SAUVEGARDE OK : $S"
for f in $F; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
