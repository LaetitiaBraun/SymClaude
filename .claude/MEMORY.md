# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-11-30** — Branche `feature/02-docker-with-devops`. Étapes 0 et 1 de `PLAN.md` terminées. Stack Docker de dev créée et démarrée (`compose.yaml`, `docker/php/Dockerfile`, `docker/php/conf.d/dev.ini`, `docker/nginx/default.conf`, `.dockerignore`) : 5 services up, PHP 8.5.13, Composer 2.11.3, verdict `verificateur` OK pour la stack (lints Symfony non exécutables, attendu). Le port 8000 renvoie 404 tant que le squelette Symfony n'existe pas. Prochaine étape : étape 2 (squelette Symfony 7.4 `--webapp` dans le conteneur php, agent `dev-symfony`) ; `docs/devops/docker-setup.md` à rédiger (agent `redacteur-docs`).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Famille d'instruments : instruments à clavier et à cordes frappées, **le piano** ; public cible : passionnés de musique et de piano ; langues de la future traduction : anglais et japonais (source : `README.md`, 2026-11-30).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).

- Stack Docker (2026-11-30) : projet Compose `ecommerce-sandbox` ; MariaDB exposée sur `127.0.0.1:3316` (`DB_PORT`) car 3306/3307 sont occupés par des MySQL Windows ; aucun `.env` pour Compose, valeurs de dev par défaut `${VAR:-défaut}` dans `compose.yaml` (surcharge : `docker compose --env-file .env.local`) ; `DATABASE_URL` et `MAILER_DSN` injectés comme variables d'environnement du conteneur php ; conteneur php sous l'utilisateur `app` (UID/GID via `HOST_UID`/`HOST_GID`, défaut 1000) ; volume `database_data` (jamais de `down -v` sans prévenir).
- Outillage Claude : l'outil Bash tourne côté Windows (chemin UNC) ; lancer les commandes Docker via `wsl.exe -d Ubuntu -- bash -c 'cd ~/TP-WEB2026-Symfony-With-Claude && ...'` (2026-11-30).

## Points ouverts

- `curl` lancé depuis le shell WSL renvoie `000` sur les ports publiés (8000/8080/8025), alors que tout répond depuis Windows : anomalie d'environnement WSL/Docker à surveiller.
- `CONVERSATION.md` (non suivi) et `.claude/settings.local.json` : ne pas committer `settings.local.json` ; décider si `CONVERSATION.md` doit être versionné.

- Catégories ou types de pianos du catalogue (entité catégorie / type à l'étape 4) : **à définir** — ne pas inventer.
