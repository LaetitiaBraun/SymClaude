#!/usr/bin/env bash
# Déploiement manuel d'une version (ADR 0009 § 4), à lancer sur le serveur, dans /srv/maison-clavier.
# Ordre : prérequis -> récupération des images -> base démarrée -> sauvegarde -> migrations -> bascule -> test de fumée.
# Arrêt au premier échec ; rien n'est arrêté avant que les images soient récupérées et la sauvegarde faite.
#
# Usage : scripts/deployer.sh <sha-de-l'image>      (SHA du commit, 7 à 40 caractères hexadécimaux)
# Retour arrière : relancer avec le SHA précédent (affiché à la fin ; conservé dans deploiement.env.precedent).
# Les migrations déjà jouées ne sont PAS annulées : elles doivent rester compatibles avec la version précédente.
# Si une migration a abîmé des données : scripts/restaurer.sh sur la sauvegarde « avant-deploiement ».
#
# Variables facultatives (essai local) : DEPLOYER_SANS_PULL=1 (images déjà présentes localement),
# TEST_FUMEE_OPTIONS (options de scripts/test-fumee.sh, ex. « --insecure --sans-hsts »), URL_TEST_FUMEE.
# Déploiement par digest : après la récupération, le digest réel de chaque image est relevé et utilisé (DIGEST_PHP et
# DIGEST_NGINX dans deploiement.env) : une étiquette déplacée ensuite sur le registre ne change rien au serveur.
# Vérification facultative de la provenance (attestation GitHub, nécessite « gh » connecté) :
#   DEPLOYER_VERIFIER_ATTESTATION=1 scripts/deployer.sh <sha>     (le script échoue si gh est absent ou la preuve fausse)
set -euo pipefail
# shellcheck source=lib.sh
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

SHA="${1:-}"
[[ "$SHA" =~ ^[0-9a-f]{7,40}$ ]] || echec "Usage : $0 <sha> (7 à 40 caractères hexadécimaux en minuscules)."

# --- 1. Prérequis -----------------------------------------------------------------------------------------
info "Prérequis"
[ -f "$FICHIER_ENV" ] || echec "$FICHIER_ENV manquant (modèle : deploiement.env.exemple)."
exiger_droits_0600 "$DIR_SECRETS/secrets.env"
[ -f "$DIR_SECRETS/secrets-db.env" ] || echec "secrets-db.env manquant (modèle : secrets-db.env.exemple)."
exiger_droits_0600 "$DIR_SECRETS/secrets-db.env"
DOMAINE="$(valeur_env DOMAINE)"
[ -n "$DOMAINE" ] || echec "DOMAINE n'est pas défini dans $FICHIER_ENV."
[ -n "$(valeur_env IMAGE)" ] || echec "IMAGE n'est pas défini dans $FICHIER_ENV."
command -v docker >/dev/null || echec "docker est introuvable."
ANCIEN="$(valeur_env IMAGE_TAG)"

# La nouvelle étiquette n'est écrite dans le fichier qu'une fois les migrations passées (voir plus bas) ;
# jusque-là elle est passée par l'environnement, qui l'emporte sur le fichier.
export IMAGE_TAG="$SHA"
# Les digests d'un déploiement précédent (écrits dans le fichier) ne doivent pas s'appliquer à la nouvelle étiquette.
export DIGEST_PHP="" DIGEST_NGINX=""
dc config -q || echec "Configuration Compose invalide."

# --- 2. Images --------------------------------------------------------------------------------------------
if [ "${DEPLOYER_SANS_PULL:-0}" = "1" ]; then
    avert "DEPLOYER_SANS_PULL=1 : aucune récupération (images locales)."
else
    info "Récupération des images ($SHA)"
    dc pull nginx php worker
    IMAGE_DEPOT="$(valeur_env IMAGE)"
    # Digest réellement récupéré (« sha256:... »), relevé dans les images locales.
    digest_de() {
        docker image inspect -f '{{range .RepoDigests}}{{println .}}{{end}}' "$1" | grep "^${IMAGE_DEPOT}@" | head -n1 | cut -d@ -f2
    }
    D_PHP="$(digest_de "$IMAGE_DEPOT:php-$SHA")"
    D_NGINX="$(digest_de "$IMAGE_DEPOT:nginx-$SHA")"
    [[ "$D_PHP" =~ ^sha256:[0-9a-f]{64}$ ]] || echec "Digest de l'image php introuvable après la récupération."
    [[ "$D_NGINX" =~ ^sha256:[0-9a-f]{64}$ ]] || echec "Digest de l'image nginx introuvable après la récupération."
    info "Digests : php @$D_PHP, nginx @$D_NGINX"
    if [ "${DEPLOYER_VERIFIER_ATTESTATION:-0}" = "1" ]; then
        command -v gh >/dev/null || echec "DEPLOYER_VERIFIER_ATTESTATION=1 mais « gh » (GitHub CLI) est introuvable."
        DEPOT_GH="${IMAGE_DEPOT#ghcr.io/}"
        info "Vérification de la provenance (attestation GitHub) de $DEPOT_GH"
        gh attestation verify "oci://$IMAGE_DEPOT@$D_PHP" --repo "$DEPOT_GH" >/dev/null || echec "Attestation invalide pour l'image php."
        gh attestation verify "oci://$IMAGE_DEPOT@$D_NGINX" --repo "$DEPOT_GH" >/dev/null || echec "Attestation invalide pour l'image nginx."
    fi
    # Compose utilise désormais « image:étiquette@digest » : seul le digest compte.
    export DIGEST_PHP="@$D_PHP" DIGEST_NGINX="@$D_NGINX"
fi

# --- 3. Base démarrée puis sauvegarde ---------------------------------------------------------------------
info "Démarrage de la base (si besoin)"
dc up -d --wait database
info "Sauvegarde avant déploiement"
"$DIR/scripts/sauvegarder.sh" --etiquette avant-deploiement

# --- 4. Migrations (nouvelle image, ancien code encore en service) -----------------------------------------
info "Migrations"
dc run --rm --no-deps php php bin/console doctrine:migrations:migrate -n --allow-no-migration

# --- 5. Bascule -------------------------------------------------------------------------------------------
info "Enregistrement de la version dans $FICHIER_ENV"
if [ -n "$ANCIEN" ] && [ "$ANCIEN" != "$SHA" ]; then
    cp -p "$FICHIER_ENV" "$FICHIER_ENV.precedent"
fi
TMP_ENV="$(mktemp "${FICHIER_ENV}.XXXXXX")"
{ grep -Ev '^(IMAGE_TAG|DIGEST_PHP|DIGEST_NGINX)=' "$FICHIER_ENV" || true
  echo "IMAGE_TAG=$SHA"; echo "DIGEST_PHP=$DIGEST_PHP"; echo "DIGEST_NGINX=$DIGEST_NGINX"; } > "$TMP_ENV"
mv "$TMP_ENV" "$FICHIER_ENV"

info "Bascule (nginx, php et worker recréés ; le worker finit son message en cours)"
dc up -d --remove-orphans --wait

# --- 6. Contrôles -----------------------------------------------------------------------------------------
info "Mode de l'application (prod, debug désactivé)"
ABOUT="$(dc exec -T php php bin/console about)"
echo "$ABOUT" | grep -Eq '^[[:space:]]*Environment[[:space:]]+prod[[:space:]]*$' || echec "L'application ne tourne pas en APP_ENV=prod."
echo "$ABOUT" | grep -Eq '^[[:space:]]*Debug[[:space:]]+false[[:space:]]*$' || echec "L'application tourne avec APP_DEBUG actif."
info "Migrations à jour ?"
dc exec -T php php bin/console doctrine:migrations:up-to-date
info "Messages en échec (Messenger)"
dc exec -T php php bin/console messenger:failed:show || true

info "Test de fumée"
URL="${URL_TEST_FUMEE:-https://$DOMAINE}"
# shellcheck disable=SC2086
"$DIR/scripts/test-fumee.sh" "$URL" ${TEST_FUMEE_OPTIONS:-} || {
    avert "Le test de fumée a échoué. Retour arrière : scripts/deployer.sh ${ANCIEN:-<sha précédent>}"
    exit 1
}

info "Déploiement de $SHA terminé (version précédente : ${ANCIEN:-aucune})."
