#!/bin/bash
# E-convention : signature de la Directrice pédagogique, copiée depuis le site de vérification vers le stockage privé. Sans argument : contrôle seul. Base inchangée.
set -euo pipefail
SRC="$(cd "${0%/*}/.." && pwd)"; APP="${EVC_APP:-$HOME/htdocs/evc}"; BASE=aa32c5b
E='^(README\.md|tests/|deploy/)'; M=$(git -C "$SRC" diff --no-renames --name-only --diff-filter=M $BASE HEAD | grep -vE "$E")
[ -z "$(git -C "$SRC" diff --no-renames --name-only --diff-filter=AD $BASE HEAD | grep -vE "$E")" ] || { echo "ARRET : fichiers ajoutés ou retirés non prévus"; exit 1; }
cd "$APP"
for f in $M; do [ "$(git hash-object "$f")" = "$(git -C "$SRC" rev-parse "$BASE:$f")" ] || { echo "ARRET : $f a changé en ligne"; exit 1; }; done
SIG="${EVC_SIGNATURE:-$HOME/htdocs/verification.ecolevirtuelledescreatifs.com/evc-registre/public/documents-assets/signature-dp.png}"; DEST=storage/app/private/signature-pedagogie.png
[ "$(git hash-object "$SIG")" = eaad5d73b6fd205e04552d66a6a1feae4a5cccf4 ] || { echo "ARRET : signature introuvable ou différente"; exit 1; }
[ ! -e "$DEST" ] || { echo "ARRET : $DEST existe déjà"; exit 1; }
echo "CONTROLE OK"; echo "MODIFIES :" $M
[ "${1:-}" = appliquer ] || exit 0
S="$HOME/sauvegarde-e-convention-signature-$(date +%Y%m%d-%H%M%S).tgz"; tar czf "$S" $M; echo "SAUVEGARDE OK : $S"
cp "$SIG" "$DEST"
for f in $M; do cp "$SRC/$f" "$f"; done
php artisan view:clear; php artisan view:cache
echo "INSTALLE"
