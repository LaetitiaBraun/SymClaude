#!/usr/bin/env bash
# Sauvegarde de la préproduction : dump MariaDB cohérent + images produits, copie locale (7 jours) puis envoi
# chiffré hors serveur par restic (7 quotidiennes, 4 hebdomadaires). À lancer par cron chaque nuit (scripts/crontab.exemple)
# et par scripts/deployer.sh avant chaque déploiement.
#
# Usage : scripts/sauvegarder.sh [--etiquette <texte>] [--locale-seulement]
#   --etiquette         ajoute un mot au nom des fichiers (ex. « avant-deploiement »)
#   --locale-seulement  ne tente pas l'envoi restic (même si restic.env existe)
#
# restic : si <dossier>/restic.env existe (droits 0600), il est chargé : RESTIC_REPOSITORY, RESTIC_PASSWORD
# (ou RESTIC_PASSWORD_FILE), AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY... Le mot de passe de restic doit AUSSI
# être conservé hors du serveur : sans lui, les sauvegardes sont illisibles. Dépôt initialisé une fois : restic init.
set -euo pipefail
# shellcheck source=lib.sh
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

ETIQUETTE=""
LOCALE_SEULEMENT=0
while [ $# -gt 0 ]; do
    case "$1" in
        --etiquette) shift; ETIQUETTE="-${1:?--etiquette attend un mot}" ;;
        --locale-seulement) LOCALE_SEULEMENT=1 ;;
        *) echec "Option inconnue : $1" ;;
    esac
    shift
done
[[ "$ETIQUETTE" =~ ^(-[A-Za-z0-9_-]+)?$ ]] || echec "Étiquette invalide (lettres, chiffres, tiret, soulignement)."

umask 077
mkdir -p "$DIR_SAUVEGARDES"
chmod 700 "$DIR_SAUVEGARDES"

HORODATAGE="$(date +%Y%m%d-%H%M%S)"
DUMP="$DIR_SAUVEGARDES/base-${HORODATAGE}${ETIQUETTE}.sql.gz"
UPLOADS="$DIR_SAUVEGARDES/uploads-${HORODATAGE}${ETIQUETTE}.tar.gz"

dc ps --status running --services 2>/dev/null | grep -qx database || echec "Le service « database » ne tourne pas."

# Les fichiers partiels n'ont jamais leur nom définitif : un échec ne laisse pas de sauvegarde en apparence valide.
nettoyer() { rm -f "$DUMP.partiel" "$UPLOADS.partiel"; }
trap nettoyer EXIT

info "Dump de la base (cohérent : une seule transaction, sans verrou)"
# Le mot de passe passe par l'environnement du processus (MYSQL_PWD), jamais par la ligne de commande.
# « messenger_messages » (file d'attente Messenger) contient des liens de vérification d'email et de réinitialisation
# de mot de passe à usage unique : ils n'ont aucune raison d'aller chez restic (audit B7). Sa structure seule est
# sauvegardée (--no-data), pour que la restauration recrée la table vide : sans elle, le worker échouerait.
dc exec -T database sh -c '
    export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
    mariadb-dump -uroot --single-transaction --routines --triggers --events --hex-blob \
        --ignore-table="$MARIADB_DATABASE.messenger_messages" "$MARIADB_DATABASE" || exit 1
    exec mariadb-dump -uroot --single-transaction --no-data "$MARIADB_DATABASE" messenger_messages' \
    | gzip -9 > "$DUMP.partiel"
gzip -t "$DUMP.partiel" || echec "Le dump est corrompu."
# mariadb-dump termine un dump complet par cette ligne : sa présence prouve que la sortie n'est pas tronquée.
gzip -dc "$DUMP.partiel" | tail -n 5 | grep -q 'Dump completed' || echec "Le dump semble incomplet (pas de ligne « Dump completed »)."
mv "$DUMP.partiel" "$DUMP"

info "Archive des images produits (volume « uploads »)"
# Conteneur ponctuel : fonctionne même si php est arrêté (premier déploiement, restauration).
dc run --rm -T --no-deps php tar -C public/uploads/products -cf - . | gzip -9 > "$UPLOADS.partiel"
gzip -t "$UPLOADS.partiel" || echec "L'archive des images est corrompue."
mv "$UPLOADS.partiel" "$UPLOADS"
trap - EXIT

info "Sauvegardes locales : $(du -h "$DUMP" | cut -f1) (base), $(du -h "$UPLOADS" | cut -f1) (images)"

# Rétention locale : 7 jours (les sauvegardes « avant-restauration » et « avant-deploiement » suivent la même règle).
find "$DIR_SAUVEGARDES" -maxdepth 1 -type f \( -name 'base-*.sql.gz' -o -name 'uploads-*.tar.gz' \) -mtime +7 -delete

# --- Envoi chiffré hors serveur ---------------------------------------------------------------------------
if [ "$LOCALE_SEULEMENT" = "1" ]; then
    avert "Envoi restic ignoré (--locale-seulement) : la sauvegarde reste sur le serveur."
    exit 0
fi
RESTIC_ENV="${RESTIC_ENV:-$DIR/restic.env}"
if [ ! -f "$RESTIC_ENV" ]; then
    avert "Pas de $RESTIC_ENV : sauvegarde locale seulement (à configurer avant l'ouverture au public)."
    exit 0
fi
command -v restic >/dev/null || echec "restic n'est pas installé (apt install restic)."
exiger_droits_0600 "$RESTIC_ENV"
set -a
# shellcheck disable=SC1090
. "$RESTIC_ENV"
set +a

info "Envoi chiffré par restic"
restic backup --tag maison-clavier --host maison-clavier "$DUMP" "$UPLOADS"
info "Rétention restic : 7 quotidiennes, 4 hebdomadaires"
restic forget --tag maison-clavier --host maison-clavier --keep-daily 7 --keep-weekly 4 --prune
info "Sauvegarde terminée."
