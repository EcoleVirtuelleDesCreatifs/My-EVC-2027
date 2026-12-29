#!/bin/bash
# E-convention : signature de la Directrice pédagogique (copiée du site de vérification vers le stockage privé) et ouverture anticipée du dépôt.
# Sans argument : contrôle seul. Ajoute une colonne (conventions.report_open_at), ne supprime rien.
SIG_ATTENDUE=eaad5d73b6fd205e04552d66a6a1feae4a5cccf4
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=aa32c5b
SIG="${EVC_SIGNATURE:-$HOME/htdocs/verification.ecolevirtuelledescreatifs.com/evc-registre/public/documents-assets/signature-dp.png}"; DEST=storage/app/private/signature-pedagogie.png
E='^(README\.md|tests/|deploy/)'; l() { git -C "$SRC" diff --no-renames --name-only --diff-filter=$1 $BASE HEAD | grep -vE "$E" || true; }
M=$(l M); N=$(l A)
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
for f in $N "$DEST"; do [ ! -e "$f" ] || { echo "ARRET : $f existe déjà"; exit 1; }; done
[ "$(git hash-object "$SIG")" = "$SIG_ATTENDUE" ] || { echo "ARRET : signature introuvable ou différente"; exit 1; }
echo "CONTROLE OK"; echo "MODIFIES :" $M; echo "AJOUTS :" $N "$DEST"
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-e-convention-signature-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
for f in $N; do cp "$SRC/$f" "$f"; done
cp "$SIG" "$DEST"; chmod 640 "$DEST"
php artisan migrate --force --path=database/migrations/2026_12_29_030000_add_report_open_at_to_conventions.php
for f in $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
