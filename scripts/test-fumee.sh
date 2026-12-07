#!/usr/bin/env bash
# Test de fumée d'une instance déployée (préproduction ou pile locale) : contrôle les points de sécurité
# qui ne doivent jamais régresser. Lecture seule : aucune donnée n'est créée ou modifiée.
#
# Usage : scripts/test-fumee.sh <URL_HTTPS> [--insecure] [--sans-hsts] [--http-url <URL_HTTP>]
#   <URL_HTTPS>   ex. https://demo.exemple.org   ou   https://maison-clavier.localhost:8443
#   --insecure    accepte un certificat auto-signé (essai local seulement)
#   --sans-hsts   n'exige pas Strict-Transport-Security (NGINX_HSTS vide, essai local)
#   --http-url    vérifie aussi la redirection 301 de HTTP vers HTTPS
# Si la pile Compose est accessible depuis cette machine (serveur de préproduction ou essai local), vérifie aussi par
# « bin/console about » que l'application tourne en prod avec le debug désactivé ; sinon ce contrôle est signalé « non fait ».
# Code de sortie : 0 si tout passe, 1 sinon.
set -uo pipefail

BASE=""
HTTP_URL=""
SANS_HSTS=0
CURL=(curl --silent --show-error --max-time 20)

while [ $# -gt 0 ]; do
    case "$1" in
        --insecure) CURL+=(--insecure) ;;
        --sans-hsts) SANS_HSTS=1 ;;
        --http-url) shift; HTTP_URL="${1:?--http-url attend une URL}" ;;
        -h|--help) sed -n '2,13p' "$0"; exit 0 ;;
        -*) echo "Option inconnue : $1" >&2; exit 2 ;;
        *) BASE="${1%/}" ;;
    esac
    shift
done
[ -n "$BASE" ] || { echo "Usage : $0 <URL_HTTPS> [--insecure] [--sans-hsts] [--http-url <URL_HTTP>]" >&2; exit 2; }
case "$BASE" in https://*) ;; *) echo "L'URL doit commencer par https://" >&2; exit 2 ;; esac

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
ECHECS=0
ok() { printf '  OK     %s\n' "$*"; }
ko() { printf '  ECHEC  %s\n' "$*"; ECHECS=$((ECHECS + 1)); }

# Valeur du premier en-tête portant ce nom (insensible à la casse), sans retour chariot.
entete() { grep -i -m1 "^$1:" "$TMP/entetes" | sed -e "s/^[^:]*:[[:space:]]*//" -e 's/\r$//'; }
statut_de() { "${CURL[@]}" -o /dev/null -w '%{http_code}' "$@"; }

echo "Test de fumée : $BASE"

# --- Page d'accueil --------------------------------------------------------------------------------------
code="$("${CURL[@]}" -D "$TMP/entetes" -o "$TMP/corps" -w '%{http_code}' "$BASE/")"
[ "$code" = "200" ] && ok "GET / répond 200" || ko "GET / répond $code (attendu 200)"

grep -qi 'démonstration' "$TMP/corps" && ok "bandeau « site de démonstration » présent" || ko "bandeau de démonstration absent"

# --- En-têtes de sécurité --------------------------------------------------------------------------------
csp="$(entete content-security-policy | tr '\n' ' ')"
# nginx et Symfony posent chacun une CSP : on les examine toutes.
csp_toutes="$(grep -i '^content-security-policy:' "$TMP/entetes" | tr -d '\r')"
if echo "$csp_toutes" | grep -q "script-src" && echo "$csp_toutes" | grep -q "'nonce-"; then
    ok "CSP complète avec nonce (bloquante)"
else
    ko "CSP complète avec nonce absente : ${csp:-aucune}"
fi
grep -qi '^content-security-policy-report-only:' "$TMP/entetes" && ko "CSP Report-Only encore présente" || ok "pas de CSP Report-Only"
echo "$csp_toutes" | grep -q "frame-ancestors 'none'" && ok "frame-ancestors 'none'" || ko "frame-ancestors absent"
echo "$csp_toutes" | grep -i 'script-src' | grep -q "unsafe-" && ko "unsafe-* dans script-src" || ok "aucun unsafe-* dans script-src"

[ -n "$(entete permissions-policy)" ] && ok "Permissions-Policy présent" || ko "Permissions-Policy absent"
[ "$(entete cross-origin-opener-policy)" = "same-origin" ] && ok "COOP same-origin" || ko "COOP absent ou différent"
entete x-robots-tag | grep -qi 'noindex' && ok "X-Robots-Tag noindex" || ko "X-Robots-Tag noindex absent"
[ "$(entete x-content-type-options)" = "nosniff" ] && ok "X-Content-Type-Options nosniff" || ko "nosniff absent"
[ -n "$(entete referrer-policy)" ] && ok "Referrer-Policy présent" || ko "Referrer-Policy absent"
if [ "$SANS_HSTS" = "1" ]; then
    ok "HSTS non exigé (--sans-hsts)"
else
    hsts="$(entete strict-transport-security)"
    if echo "$hsts" | grep -q 'max-age='; then ok "HSTS : $hsts"; else ko "HSTS absent"; fi
    echo "$hsts" | grep -qi 'preload' && ko "HSTS contient « preload » (interdit par l'ADR 0008)"
fi

[ -z "$(entete x-powered-by)" ] && ok "pas de X-Powered-By" || ko "X-Powered-By présent : $(entete x-powered-by)"
[ -z "$(entete x-debug-token)" ] && ok "pas de X-Debug-Token" || ko "X-Debug-Token présent (mode debug ?)"
if entete server | grep -Eq '[0-9]+\.[0-9]+'; then ko "version du serveur divulguée : $(entete server)"; else ok "version de nginx masquée"; fi

# --- Chemins qui ne doivent pas exister -------------------------------------------------------------------
for chemin in /_profiler /_wdt/abc /_profiler/latest /index.php /.env /composer.json /admin/_ea_ui_kit; do
    c="$(statut_de "$BASE$chemin")"
    [ "$c" = "404" ] && ok "$chemin -> 404" || ko "$chemin répond $c (attendu 404)"
done

c="$(statut_de "$BASE/robots.txt")"
[ "$c" = "200" ] && "${CURL[@]}" "$BASE/robots.txt" | grep -q 'Disallow: /' && ok "robots.txt interdit tout" || ko "robots.txt incorrect (code $c)"

# --- Hôte inconnu : connexion coupée sans réponse (444) ---------------------------------------------------
"${CURL[@]}" -o /dev/null -H 'Host: inconnu.invalid' "$BASE/" 2>/dev/null
rc=$?
if case "$rc" in 52|56|35|92) true ;; *) false ;; esac; then ok "hôte inconnu coupé (curl code $rc)"; else ko "hôte inconnu non coupé (curl code $rc, attendu 52 ou 92 en HTTP/2)"; fi

# --- Rapports CSP : corps limité à 16 Kio -----------------------------------------------------------------
head -c 20000 /dev/zero | tr '\0' 'a' > "$TMP/gros"
c="$("${CURL[@]}" -o /dev/null -w '%{http_code}' -X POST -H 'Content-Type: application/csp-report' --data-binary "@$TMP/gros" "$BASE/csp-rapport")"
[ "$c" = "413" ] && ok "/csp-rapport refuse 20 Kio (413)" || ko "/csp-rapport : code $c pour 20 Kio (attendu 413)"

# --- Redirection HTTP -> HTTPS ----------------------------------------------------------------------------
if [ -n "$HTTP_URL" ]; then
    c="$("${CURL[@]}" -o /dev/null -D "$TMP/http" -w '%{http_code}' "${HTTP_URL%/}/")"
    loc="$(grep -i -m1 '^location:' "$TMP/http" | tr -d '\r')"
    if [ "$c" = "301" ] && echo "$loc" | grep -qi 'https://'; then ok "HTTP -> HTTPS : 301 ($loc)"; else ko "redirection HTTP : code $c, $loc"; fi
    c="$(statut_de "${HTTP_URL%/}/.well-known/acme-challenge/absent")"
    [ "$c" = "404" ] && ok "défi ACME servi en HTTP (404 pour un jeton absent, pas de redirection)" || ko "défi ACME : code $c (attendu 404)"
fi

# --- Mode de l'application (nécessite l'accès à la pile Compose, donc pas depuis un poste distant) ----------
RACINE="$(cd "$(dirname "$0")/.." && pwd)"
ABOUT="$(cd "$RACINE" && command -v docker >/dev/null \
    && export COMPOSE_FILE="${COMPOSE_FILE:-compose.prod.yaml}" COMPOSE_ENV_FILES="${COMPOSE_ENV_FILES:-$RACINE/deploiement.env}" \
    && [ -n "$(docker compose ps -q php 2>/dev/null)" ] \
    && docker compose exec -T php php bin/console about 2>/dev/null)"
if [ -z "$ABOUT" ]; then
    printf '  NON FAIT  mode de l'"'"'application (pile Compose inaccessible d'"'"'ici)\n'
else
    echo "$ABOUT" | grep -Eq '^[[:space:]]*Environment[[:space:]]+prod[[:space:]]*$' && ok "APP_ENV=prod" || ko "l'application ne tourne pas en APP_ENV=prod"
    echo "$ABOUT" | grep -Eq '^[[:space:]]*Debug[[:space:]]+false[[:space:]]*$' && ok "APP_DEBUG désactivé" || ko "APP_DEBUG actif"
fi

echo
if [ "$ECHECS" -eq 0 ]; then echo "Test de fumée RÉUSSI."; exit 0; fi
echo "Test de fumée : $ECHECS ÉCHEC(S)."
exit 1
