#!/bin/bash
# Rappel : la pénalité n’est annoncée que si elle s’appliquera. Conditions de paiement CM et DG alignées sur le nouveau délai.
# Sans argument : contrôle seul. Aucun changement de structure.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=01f0308
E='^(README\.md|database/seeders/|tests/|deploy/)'; l() { git -C "$SRC" diff --no-renames --name-only --diff-filter=$1 $BASE HEAD | grep -vE "$E" || true; }
M=$(l M); N=$(l A)
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
echo "CONTROLE OK"; echo "MODIFIES :" $M; echo "AJOUTS :" $N
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-rappel-penalite-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N; do mkdir -p "${f%/*}"; cp "$SRC/$f" "$f"; done
php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (["DG" => [" après 2 mois (le 20 du mois)", " dans les 2 mois qui suivent le premier versement"], "CM" => [" après 1 mois (le 15 du mois)", " dans le mois qui suit le premier versement"]] as $c => [$x, $y]) {
  $f = App\Models\Formation::where("code", $c)->first(); if ($f) { $f->update(["pay_rule" => str_replace($x, $y, $f->pay_rule)]); echo $c, " : ", $f->pay_rule, PHP_EOL; } }'
for f in $M; do cp "$SRC/$f" "$f"; done
if [ -f bootstrap/cache/routes-v7.php ]; then php artisan route:cache; fi
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
