#!/usr/bin/env bash
# Restauration d'une sauvegarde (base et, si fournie, images produits). DESTRUCTIF : la base actuelle est
# remplacée. Une sauvegarde de sécurité « avant-restauration » est faite d'abord (sauf --sans-sauvegarde).
#
# Usage : scripts/restaurer.sh <base-AAAAMMJJ-HHMMSS.sql.gz> [<uploads-AAAAMMJJ-HHMMSS.tar.gz>] [--oui] [--sans-sauvegarde]
#
# Depuis restic (sauvegarde hors serveur) : récupérer d'abord les fichiers, puis lancer ce script dessus.
#   set -a; . restic.env; set +a
#   restic snapshots --tag maison-clavier
#   restic restore latest --tag maison-clavier --target /tmp/restauration
#   find /tmp/restauration -name 'base-*.sql.gz'
# Les sauvegardes locales de <dossier>/sauvegardes/ servent aussi telles quelles.
set -euo pipefail
# shellcheck source=lib.sh
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

FICHIERS=()
OUI=0
SANS_SAUVEGARDE=0
while [ $# -gt 0 ]; do
    case "$1" in
        --oui) OUI=1 ;;
        --sans-sauvegarde) SANS_SAUVEGARDE=1 ;;
        -*) echec "Option inconnue : $1" ;;
        *) FICHIERS+=("$1") ;;
    esac
    shift
done
[ "${#FICHIERS[@]}" -ge 1 ] && [ "${#FICHIERS[@]}" -le 2 ] || echec "Usage : $0 <base.sql.gz> [<uploads.tar.gz>] [--oui] [--sans-sauvegarde]"
BASE_SQL="${FICHIERS[0]}"
ARCHIVE_UPLOADS="${FICHIERS[1]:-}"
[ -f "$BASE_SQL" ] || echec "Fichier introuvable : $BASE_SQL"
gzip -t "$BASE_SQL" || echec "$BASE_SQL n'est pas une archive gzip valide."
if [ -n "$ARCHIVE_UPLOADS" ]; then
    [ -f "$ARCHIVE_UPLOADS" ] || echec "Fichier introuvable : $ARCHIVE_UPLOADS"
    gzip -t "$ARCHIVE_UPLOADS" || echec "$ARCHIVE_UPLOADS n'est pas une archive gzip valide."
fi

if [ "$OUI" != "1" ]; then
    echo "ATTENTION : la base « $(valeur_env DOMAINE) » va être REMPLACÉE par : $BASE_SQL"
    [ -n "$ARCHIVE_UPLOADS" ] && echo "Les images produits seront restaurées depuis : $ARCHIVE_UPLOADS"
    read -r -p "Taper « oui » pour continuer : " reponse
    [ "$reponse" = "oui" ] || echec "Abandon."
fi

dc up -d --wait database

if [ "$SANS_SAUVEGARDE" != "1" ]; then
    info "Sauvegarde de sécurité de l'état actuel"
    "$DIR/scripts/sauvegarder.sh" --etiquette avant-restauration --locale-seulement
fi

info "Arrêt de l'application (nginx, php, worker) ; la base reste démarrée"
dc stop nginx worker php

info "Remplacement de la base"
dc exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot -e "DROP DATABASE IF EXISTS \`$MARIADB_DATABASE\`; CREATE DATABASE \`$MARIADB_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"'
gzip -dc "$BASE_SQL" | dc exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot "$MARIADB_DATABASE"'

if [ -n "$ARCHIVE_UPLOADS" ]; then
    info "Restauration des images produits"
    # Conteneur ponctuel (php est arrêté) : le volume « uploads » est monté par le service.
    gzip -dc "$ARCHIVE_UPLOADS" | dc run --rm -T --no-deps php tar -C public/uploads/products -xf -
fi

info "Redémarrage de l'application"
dc up -d --wait
info "Restauration terminée. Vérifier : scripts/test-fumee.sh https://$(valeur_env DOMAINE)"
