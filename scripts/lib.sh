#!/usr/bin/env bash
# Fonctions communes aux scripts d'exploitation de la préproduction. À « sourcer », pas à exécuter.
# Disposition attendue sur le serveur (/srv/maison-clavier) :
#   compose.prod.yaml  deploiement.env  secrets.env  secrets-db.env  restic.env (facultatif)  scripts/  sauvegardes/
#
# Variables d'environnement reconnues (utiles pour l'essai local, inutiles sur le serveur) :
#   COMPOSE_FILE       fichier(s) Compose (défaut : compose.prod.yaml)
#   FICHIER_ENV        fichier non secret de déploiement (défaut : <dossier>/deploiement.env)
#   DIR_SAUVEGARDES    dossier des sauvegardes locales (défaut : <dossier>/sauvegardes)
#   DIR_SECRETS        dossier de secrets.env et secrets-db.env (défaut : <dossier>)

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$DIR"

export COMPOSE_FILE="${COMPOSE_FILE:-compose.prod.yaml}"
FICHIER_ENV="${FICHIER_ENV:-$DIR/deploiement.env}"
# Compose lit ce fichier (et non le .env du dossier courant) pour interpoler IMAGE, IMAGE_TAG, DOMAINE...
export COMPOSE_ENV_FILES="$FICHIER_ENV"
DIR_SAUVEGARDES="${DIR_SAUVEGARDES:-$DIR/sauvegardes}"
DIR_SECRETS="${DIR_SECRETS:-$DIR}"

info() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
avert() { printf '\033[1;33mAVERTISSEMENT :\033[0m %s\n' "$*" >&2; }
echec() { printf '\033[1;31mERREUR :\033[0m %s\n' "$*" >&2; exit 1; }

dc() { docker compose "$@"; }

# Lit la valeur d'une variable « CLE=valeur » du fichier de déploiement (sans l'exécuter).
valeur_env() {
    local cle="$1" fichier="${2:-$FICHIER_ENV}"
    [ -f "$fichier" ] || return 0
    grep -E "^${cle}=" "$fichier" | tail -n1 | cut -d= -f2- | sed -e "s/^['\"]//" -e "s/['\"]$//" || true
}

# Refuse un fichier de secrets lisible par d'autres que son propriétaire.
exiger_droits_0600() {
    local f="$1"
    [ -f "$f" ] || echec "Fichier manquant : $f"
    local droits
    droits="$(stat -c '%a' "$f")"
    [ "$droits" = "600" ] || echec "$f doit avoir les droits 0600 (actuellement $droits) : chmod 600 $f"
}
