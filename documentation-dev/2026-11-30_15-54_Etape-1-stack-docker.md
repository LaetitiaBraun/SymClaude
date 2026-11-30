# Étape 1 — Stack Docker de dev

- **Date** : 2026-11-30 15:54
- **Branche** : feature/02-docker-with-devops

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| devops | sonnet | création de la stack (compose, Dockerfile php, config nginx), build et démarrage — OK |
| verificateur | haiku | contrôle de la stack — OK ; lints Symfony / PHPUnit non exécutables (attendu) |

**Échecs et reprises** : `devops` — premier `docker compose up` interrompu par un timeout de l'outil, relancé avec succès ; `opcache` retiré de `docker-php-ext-install` (intégré au cœur de PHP 8.5, l'installation échouait).

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/conf.d/dev.ini` — créé
- `docker/nginx/default.conf` — créé
- `.dockerignore` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-11-30_15-54_Etape-1-stack-docker.md` — créé

## Résumé des changements

- 5 services (projet Compose `ecommerce-sandbox`) :
  - `nginx` 1.27-alpine sur le port 8000, qui sert `public/` et `/uploads/products/` ;
  - `php` 8.5-fpm (build local) avec `intl`, `pdo_mysql`, `zip` et `gd`, plus Composer 2.11.3, sans Node.js, sous l'utilisateur `app` (UID 1000) ;
  - `database` MariaDB 11.4, avec le volume `database_data` et un healthcheck ;
  - `phpmyadmin` sur le port 8080 ;
  - `mailer` (Mailpit) sur le port 8025, SMTP interne `mailer:1025`.
- MariaDB est exposée sur `127.0.0.1:3316` : les ports 3306 et 3307 sont occupés par des `mysqld.exe` Windows.
- Les identifiants de dev ne sont pas sensibles et sont surchargeables via `${VAR:-défaut}`. Aucun `.env` n'est créé. `DATABASE_URL` et `MAILER_DSN` sont injectés dans le conteneur php.
- `PLAN.md` : étape 1 cochée. La tâche de rédaction de `docs/devops/docker-setup.md` y est ajoutée.

## Raison

Étape 1 de `PLAN.md` : fournir l'environnement de dev conteneurisé, avec nginx et php-fpm séparés, prêt pour générer le squelette Symfony à l'étape 2.

## Vérification

`verificateur` : **OK** pour la stack.
- `compose config` est valide, les 5 services sont up, `database` et `mailer` sont healthy.
- PHP 8.5.13 avec toutes les extensions attendues, Composer présent, utilisateur `app`.
- HTTP : 8080 et 8025 renvoient 200, 8000 renvoie 404 (attendu, pas de `public/index.php`).
- Lints Symfony et PHPUnit **non exécutables** (`bin/console` absent) : attendu avant l'étape 2.
- Remarque : `curl` depuis WSL renvoie `000` alors que tout répond depuis Windows (noté en point ouvert).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions » et « Points ouverts ».

## Message de commit proposé

```
feat: ajouter la stack Docker de dev (nginx, php 8.5-fpm, MariaDB, phpMyAdmin, Mailpit)
```
