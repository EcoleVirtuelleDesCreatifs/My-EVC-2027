#!/bin/bash
# Mise en ligne du RECO 60 « espace entreprise ». Sans argument : contrôle seul, rien n'est modifié.
#   bash ~/evc-compare/deploy/reco-60-responsable.sh            contrôle
#   bash ~/evc-compare/deploy/reco-60-responsable.sh appliquer  sauvegarde, puis installe
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=3d5aa54
nb() { echo $#; }
stop() { echo "ARRET : $1"; exit 1; }
cd "$APP"
MSG=app/Services/MessagingService.php
EXCLUS='^(README\.md|tests/|deploy/)'
MODIFIES=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=M $BASE HEAD | grep -vE "$EXCLUS")
NOUVEAUX=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=A $BASE HEAD | grep -vE "$EXCLUS")
RETIRES=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=D $BASE HEAD | grep -vE "$EXCLUS" || true)
[ -n "$MODIFIES" ] && [ -n "$NOUVEAUX" ] || stop "liste de fichiers vide"
[ -z "$(git -C "$SRC" status --porcelain)" ] || stop "la copie de comparaison contient des changements"

# Chaque fichier en ligne doit être exactement celui qui a servi de base
for f in $MODIFIES $RETIRES; do
  attendu=$(git -C "$SRC" rev-parse "$BASE:$f")
  [ "$f" = "$MSG" ] && attendu=d6caa1d0463306a6f7c78fa35c06b4ecf53ac7e8   # version propre au serveur, complétée sans être remplacée
  [ "$(git hash-object "$f")" = "$attendu" ] || stop "$f a changé en ligne"
done
for f in $NOUVEAUX; do [ ! -e "$f" ] || stop "$f existe déjà en ligne"; done
echo "CONTROLE OK : $(nb $MODIFIES) fichiers à remplacer, $(nb $NOUVEAUX) à ajouter, $(nb $RETIRES) à retirer"
[ "${1:-}" = appliquer ] || exit 0

S="$HOME/sauvegarde-reco60-responsable-$(date +%Y%m%d-%H%M%S)"; umask 077; mkdir "$S"
tar czf "$S/fichiers.tgz" $MODIFIES $RETIRES
echo "$NOUVEAUX" > "$S/fichiers-ajoutes.txt"
CNF="$S/.cnf"; trap 'rm -f "$CNF"' EXIT
NOM=$(CNF="$CNF" php -r '
require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config("database.connections.mysql"); $q = fn ($v) => "\"".addcslashes((string) $v, "\\\"")."\"";
file_put_contents(getenv("CNF"), "[client]\nhost=".$q($c["host"])."\nport=".$q($c["port"])."\nuser=".$q($c["username"])."\npassword=".$q($c["password"])."\n"); echo $c["database"];')
mysqldump --defaults-extra-file="$CNF" --single-transaction --no-tablespaces "$NOM" > "$S/base.sql"
grep -q "Dump completed" "$S/base.sql" || stop "sauvegarde de la base incomplète"
gzip "$S/base.sql"
echo "SAUVEGARDE OK : $S"
umask 022

copier() { for f in "$@"; do [ "$f" = "$MSG" ] && continue; mkdir -p "${f%/*}"; cp "$SRC/$f" "$f"; done; }
M=$(echo "$NOUVEAUX" | grep '^database/migrations/'); copier $M
php artisan migrate --force
copier $(echo "$NOUVEAUX" | grep -v '^database/migrations/') $MODIFIES
php -r '
$f = $argv[1]; $s = file_get_contents($f);
foreach (["[\"etudiant\", \"formateur\"]))->get();" => "[\"etudiant\", \"formateur\", \"entreprise\"]))->get();",
  "default => User::where(\"status\", \"actif\")->get()," => "default => User::where(\"status\", \"actif\")->whereDoesntHave(\"roles\", fn (\$q) => \$q->where(\"name\", \"entreprise\"))->get(),"] as $a => $b) {
  [$a, $b] = str_replace("\"", chr(39), [$a, $b]);
  if (substr_count($s, $a) !== 1) { fwrite(STDERR, "ARRET : messagerie non reconnue\n"); exit(1); }
  $s = str_replace($a, $b, $s);
}
file_put_contents($f, $s);' "$MSG"
rm -f $RETIRES
php artisan route:cache; php artisan view:clear; php artisan view:cache
echo "INSTALLE"
