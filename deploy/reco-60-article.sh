#!/bin/bash
# RECO 60 : article de présentation des entreprises. Sans argument : contrôle seul.
# Base : ajoute une colonne facultative à « news » (sauvegarde de la table avant).
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=5dd93ff
M="app/Models/News.php app/Models/RecoCompany.php app/Livewire/Admin/ActualiteEditeur.php app/Livewire/Gestion/RecoEntreprises.php resources/views/livewire/admin/actualite-editeur.blade.php resources/views/livewire/gestion/reco-entreprises.blade.php resources/views/livewire/entreprise/accueil.blade.php resources/views/livewire/etudiant/_reco-entreprise.blade.php"
N=database/migrations/2026_12_17_030000_add_reco_company_to_news.php
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
[ ! -e "$N" ] || { echo "ARRET : $N existe déjà"; exit 1; }
echo "CONTROLE OK"
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-reco60-article-$(date +%Y%m%d-%H%M%S)"; umask 077; mkdir "$S"; tar czf "$S/fichiers.tgz" $M
php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $n = DB::table("news")->get(); file_put_contents($argv[1], json_encode($n, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)); echo "ARTICLES SAUVEGARDES : ", $n->count(), "\n";' "$S/news.json"
[ -s "$S/news.json" ] || { echo "ARRET : sauvegarde vide"; exit 1; }
echo "SAUVEGARDE OK : $S"; umask 022
cp "$SRC/$N" "$N"; php artisan migrate --force --path="$N"
for f in $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
