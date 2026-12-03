# Documentation de la stack Docker de dev

- **Date** : 2026-12-02 10:08
- **Branche** : feature/03-install-dev-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; relecture de la page contre `compose.yaml`, `docker/nginx/default.conf` et `docker/php/Dockerfile` ; deux corrections ; mise à jour de `PLAN.md` et de la mémoire ; rédaction de la fiche |
| redacteur-docs | haiku | Rédaction de `docs/devops/docker-setup.md` : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/devops/docker-setup.md` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_10-08_Doc-docker-setup.md` — créé

## Résumé des changements

- Nouvelle page `docs/devops/docker-setup.md`, en 7 sections :
  1. vue d'ensemble des 5 services, séparation Nginx / PHP-FPM et ports ;
  2. prérequis WSL2 ;
  3. premier démarrage, avec la création d'`APP_SECRET` ;
  4. variables Compose et variables injectées, utilisateur `app`, configuration PHP et Nginx, volume `database_data` (avertissement sur `down -v`) ;
  5. commandes courantes ;
  6. uploads et médias (Vich, Liip) ;
  7. dépannage.
- Corrections de la session principale :
  - le contrôle d'`APP_SECRET` devient une commande qui n'affiche pas le secret (`grep -cE '^APP_SECRET=.+' .env.local`) ;
  - la mention « à confirmer » est retirée du point `Invoke-WebRequest` (comportement constaté le 2026-12-02) et remplacée par la commande `curl.exe` exacte.
- `PLAN.md` : tâche cochée à l'étape 1, étape 12 ajustée. Mémoire : « Point de reprise » réécrit (phrases périmées retirées), « À faire » scindé (`docker-setup.md` fait, `overview.md` reste à faire).

## Raison

Tâche ouverte de l'étape 1 de `PLAN.md` et §9 de `CLAUDE.md` : documenter la stack Docker maintenant qu'elle existe.

## Vérification

Sans objet (documentation seulement). Relecture croisée de la session principale : services, images, ports, variables, montages, healthcheck, configuration Nginx (`client_max_body_size 20m`, bloc `/uploads/products/` avec `expires 7d`, `fastcgi_pass php:9000`, autres `.php` en 404) et Dockerfile (extensions, `gd` avec webp, `composer:2`, utilisateur `app` dans `www.conf`) : conformes.

Points restants, signalés dans la page :
- l'URL du dépôt dans `git clone` est un exemple à remplacer ;
- l'installation de Docker sur un autre poste reste « à confirmer ».

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « À faire » mis à jour.

## Message de commit proposé

```
docs: ajouter la documentation de la stack Docker de dev
```
