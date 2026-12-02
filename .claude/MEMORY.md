# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02 10:04** — Branche `feature/03-install-dev-symfony`. **Étape 3 terminée** (bundles installés, `verificateur` OK) mais **pas encore committée** à cette heure : en début de session, vérifier `git status` et `git log`. Prochaine étape : étape 4 (modèle de données), bloquée en partie par le point ouvert sur les catégories de pianos. Étapes 0, 1 et 2 de `PLAN.md` terminées et committées (`672b4fa`) ; étape 2 revérifiée le 2026-12-02 (tout OK). `APP_SECRET` était vide dans `.env.local` : secret généré le 2026-12-02 (fichier non versionné : à régénérer sur un autre poste avec `openssl rand -hex 32`). Si la stack est arrêtée (redémarrage du poste) : `docker compose up -d` depuis WSL ; pour un arrêt propre avant extinction : `docker compose stop`. Stack Docker démarrée (5 services, PHP 8.5.13). Squelette Symfony 7.4.25 LTS `--webapp` généré à la racine (Doctrine ORM 3.8, AssetMapper, Stimulus, ux-turbo, Messenger, Migrations) : `bin/console about`, connexion MariaDB et page « Welcome to Symfony » (404 dev sans route) OK ; lints container/Twig/YAML OK ; PHPUnit configuré, aucun test. `compose.yaml` intact (recettes Docker Flex désactivées). Aucune entité, aucun contrôleur, aucune migration. Prochaine étape : étape 3 (bundles : Vich, Liip, EasyAdmin 5, ux-twig-component, ux-live-component, workflow, fixtures + Foundry, agent `dev-symfony`) ; `docs/devops/docker-setup.md` toujours à rédiger (agent `redacteur-docs`).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-11-30)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry) — agent `dev-symfony` (2026-12-02)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Famille d'instruments : instruments à clavier et à cordes frappées, **le piano** ; public cible : passionnés de musique et de piano ; langues de la future traduction : anglais et japonais (source : `README.md`, 2026-11-30).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Stack Docker (2026-11-30) : projet Compose `ecommerce-sandbox` ; MariaDB exposée sur `127.0.0.1:3316` (`DB_PORT`) car 3306/3307 sont occupés par des MySQL Windows ; aucun `.env` pour Compose, valeurs de dev par défaut `${VAR:-défaut}` dans `compose.yaml` (surcharge : `docker compose --env-file .env.local`) ; `DATABASE_URL` et `MAILER_DSN` injectés comme variables d'environnement du conteneur php ; conteneur php sous l'utilisateur `app` (UID/GID via `HOST_UID`/`HOST_GID`, défaut 1000) ; volume `database_data` (jamais de `down -v` sans prévenir).
- Outillage Claude : l'outil Bash tourne côté Windows (chemin UNC) ; lancer les commandes Docker via `wsl.exe -d Ubuntu -- bash -c 'cd ~/TP-WEB2026-Symfony-With-Claude && ...'` (2026-11-30).
- Squelette Symfony (2026-11-30) : recettes Docker Flex désactivées (`extra.symfony.docker: false` dans `composer.json`) pour protéger `compose.yaml` ; `composer.json` exige `php >=8.5` ; `.env` contient les valeurs de dev non sensibles (`DATABASE_URL` MariaDB, `MAILER_DSN` Mailpit) et `APP_SECRET=` vide ; le secret réel est dans `.env.local` (ignoré, à régénérer sur chaque poste) ; pas de `.env.dev`.
- `strict_types` : exception pour les fichiers régénérés automatiquement par Symfony (`config/reference.php`), qui perdent toute modification manuelle ; règle notée dans `CLAUDE.md` §2.2 (2026-11-30).
- `.claude/settings.local.json` ignoré par git (autorisations propres au poste) (2026-11-30).
- Bundles (2026-12-02) : les recettes `recipes-contrib` ne sont pas activées, donc Vich et Liip sont enregistrés dans `config/bundles.php` et configurés à la main (`vich_uploader.yaml` : mapping `products` ; `liip_imagine.yaml` : driver `gd`, filtres `product_thumb` 150×150 et `product_card` 400×300, cache dans `public/media/cache`). Le contenu de `public/uploads/` est ignoré par git, sauf `public/uploads/products/.gitkeep`.
- `CONVERSATION.md` est versionné (journal des échanges utilisateur/Claude, tenu par l'utilisateur) (2026-11-30).

## Points ouverts

- `curl` lancé depuis le shell WSL renvoie `000` sur les ports publiés (8000/8080/8025), alors que tout répond depuis Windows : anomalie d'environnement WSL/Docker à surveiller.
- Catégories ou types de pianos du catalogue (entité catégorie / type à l'étape 4) : **à définir** — ne pas inventer.
