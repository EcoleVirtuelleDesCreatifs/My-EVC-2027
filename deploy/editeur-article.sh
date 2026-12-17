#!/bin/bash
# Contenus : éditeur d'article pour les actualités. Sans argument : contrôle seul. Aucune modification de la base.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=92bd42d
M="app/Support/ProjectBrief.php app/Models/News.php app/Livewire/Admin/Actualites.php resources/views/livewire/admin/actualites.blade.php routes/web.php app/Support/Menu.php public/assets/app/js/myevc.js public/assets/app/css/myevc.css public/assets/site/css/site.css"
N="app/Livewire/Admin/ActualiteEditeur.php resources/views/livewire/admin/actualite-editeur.blade.php"
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
echo "CONTROLE OK"
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-editeur-article-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N $M; do cp "$SRC/$f" "$f"; done
php artisan route:cache; php artisan view:clear; php artisan view:cache
echo "INSTALLE"
