#!/usr/bin/env bash
# Essai local de la pile de production, sans toucher à la stack de dev (projet Compose « maison-clavier-prod-local »).
#
# Usage : scripts/prod-local.sh <commande>
#   preparer   génère var/prod-local/ : certificat auto-signé, secrets aléatoires, deploiement.env
#              (variables : IMAGE_TAG, défaut « local » ; IMAGE, défaut « maison-clavier » = images locales)
#   demarrer   préparer si besoin, puis docker compose up -d --wait (les images <IMAGE>:php-<tag> et :nginx-<tag> doivent exister)
#   fumee      rejoue scripts/test-fumee.sh sur la pile locale (avec le contrôle prod/debug)
#   statut     docker compose ps
#   arreter    docker compose down -v : SUPPRIME les conteneurs ET LES VOLUMES de ce projet prod-local (jamais ceux du dev)
# Construction des images locales :
#   docker build --target prod       -t maison-clavier:php-local   .
#   docker build --target nginx-prod -t maison-clavier:nginx-local .
# Site : https://maison-clavier.localhost:8443 (certificat auto-signé)  ·  Mailpit : http://127.0.0.1:8026
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

DOSSIER="var/prod-local"
DOMAINE_LOCAL="maison-clavier.localhost"
export COMPOSE_FILE="compose.prod.yaml:compose.prod-local.yaml"
export COMPOSE_PROJECT_NAME="maison-clavier-prod-local"
export COMPOSE_ENV_FILES="$DOSSIER/deploiement.env"

aleatoire() { openssl rand -hex "$1"; }

preparer() {
    umask 077
    mkdir -p "$DOSSIER/acme" "$DOSSIER/certs/live/$DOMAINE_LOCAL" "$DOSSIER/certs/archive/$DOMAINE_LOCAL"
    if [ ! -f "$DOSSIER/certs/live/$DOMAINE_LOCAL/fullchain.pem" ]; then
        openssl req -x509 -newkey rsa:2048 -sha256 -days 30 -nodes \
            -keyout "$DOSSIER/certs/live/$DOMAINE_LOCAL/privkey.pem" \
            -out "$DOSSIER/certs/live/$DOMAINE_LOCAL/fullchain.pem" \
            -subj "/CN=$DOMAINE_LOCAL" -addext "subjectAltName=DNS:$DOMAINE_LOCAL" 2>/dev/null
        # Lisible par l'utilisateur nginx du conteneur (certificat d'essai, sans valeur).
        chmod 644 "$DOSSIER/certs/live/$DOMAINE_LOCAL/"*.pem
        chmod 755 "$DOSSIER/certs" "$DOSSIER/certs/live" "$DOSSIER/certs/archive" "$DOSSIER/certs/archive/$DOMAINE_LOCAL" "$DOSSIER/certs/live/$DOMAINE_LOCAL" "$DOSSIER/acme"
        echo "Certificat auto-signé créé (30 jours)."
    fi
    if [ ! -f "$DOSSIER/secrets-db.env" ]; then
        local mdp_app mdp_root
        mdp_app="$(aleatoire 16)"; mdp_root="$(aleatoire 16)"
        printf '%s\n' "MARIADB_DATABASE=app" "MARIADB_USER=app" "MARIADB_PASSWORD=$mdp_app" "MARIADB_ROOT_PASSWORD=$mdp_root" "MARIADB_ROOT_HOST=localhost" > "$DOSSIER/secrets-db.env"
        printf '%s\n' \
            "APP_SECRET=$(aleatoire 32)" \
            "DATABASE_URL=mysql://app:${mdp_app}@database:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4" \
            "MAILER_DSN=smtp://mailer:1025" \
            "DEFAULT_URI=https://$DOMAINE_LOCAL:8443" \
            "SYMFONY_TRUSTED_HOSTS='^maison-clavier\\.localhost$'" \
            > "$DOSSIER/secrets.env"
        echo "Secrets d'essai générés (aléatoires, propres à cet essai)."
    fi
    if [ ! -f "$DOSSIER/deploiement.env" ]; then
        printf '%s\n' \
            "IMAGE=${IMAGE:-maison-clavier}" \
            "IMAGE_TAG=${IMAGE_TAG:-local}" \
            "DOMAINE=$DOMAINE_LOCAL" \
            "NGINX_HSTS=" \
            "NGINX_HTTPS_PORT=:8443" \
            "LETSENCRYPT_DIR=./$DOSSIER/certs" \
            "ACME_DIR=./$DOSSIER/acme" \
            > "$DOSSIER/deploiement.env"
    fi
}

case "${1:-}" in
    preparer) preparer ;;
    demarrer) preparer; docker compose up -d --wait ;;
    statut) docker compose ps ;;
    fumee) scripts/test-fumee.sh "https://$DOMAINE_LOCAL:8443" --insecure --sans-hsts --http-url "http://$DOMAINE_LOCAL:8088" ;;
    arreter)
        echo "Suppression des conteneurs et des volumes du projet « $COMPOSE_PROJECT_NAME » uniquement."
        docker compose down -v --remove-orphans
        ;;
    *) sed -n '2,16p' "$0"; exit 2 ;;
esac
