# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02 10:43** — Branche `feature/04-architecture`. Étapes 0 à 4 de `PLAN.md` terminées ; les étapes 0 à 3 et les docs sont committées (dernier commit `64a790d`). **L'étape 4 n'est pas encore committée** à cette heure : en début de session, vérifier `git status` et `git log`. Étape 4 : 5 entités, enum `OrderStatus`, 4 repositories, migration `Version20261202093723` appliquée (réversible), 20 tests unitaires, `verificateur` OK. Aucun contrôleur, aucune factory. `APP_SECRET` généré le 2026-12-02 dans `.env.local` (non versionné : à régénérer sur un autre poste avec `openssl rand -hex 32`). Stack : `docker compose up -d` depuis WSL ; arrêt propre avant extinction : `docker compose stop` (procédure complète : `docs/devops/docker-setup.md`). **Prochaine étape :** étape 5 (données de démo, agent `testeur`), qui attend la **liste des catégories** de pianos (voir « Points ouverts »).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-11-30)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry) — agent `dev-symfony` (2026-12-02)
- [x] Rédiger `docs/devops/docker-setup.md` — agent `redacteur-docs` (2026-12-02)
- [x] Rédiger `docs/architecture/overview.md` — agent `redacteur-docs` (2026-12-02) ; à tenir à jour à chaque étape (badges « En place » / « Prévu »)
- [x] Modèle de données (étape 4) : entités, migration, tests — `architecte` → `dev-symfony` → `migrations` → `testeur` → `verificateur` (2026-12-02)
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
- Modèle de données de l'étape 4 : schéma dans `docs/architecture/database-schema.md` ; entités `User` (table `app_user`), `Category`, `Product`, `Order` (table `customer_order`), `OrderItem` ; dates `DateTimeImmutable` via `Clock::get()->now()` (2026-12-02).
- Identifiants : UUIDv7 pour **toutes** les entités (Category et OrderItem compris), créés dans le constructeur, propriété `readonly`, `BINARY(16)` sur MariaDB — ADR 0001 (2026-12-02).
- Workflow `order_process` : colonne `status` `VARCHAR(32)` `enumType: OrderStatus` ; `MethodMarkingStore` natif (gère les BackedEnum en 7.4) via `getMarking()`/`setMarking(OrderStatus, array)` `@internal`, lecture par `getStatus()`, **aucun `setStatus()`** ; `Order` créée à la validation du panier, à l'état `cart`, puis passée à `pending_payment` dans la même transaction — ADR 0002 (2026-12-02).
- `OrderItem` : créé seulement par `Order::addItem()`, propriétés `readonly`, aucun setter ; lien `product` nullable `SET NULL` ; total de ligne calculé, total de commande stocké — ADR 0003 (2026-12-02).
- Catégories : entité `Category` (nom unique) gérée en back-office, `Product.category` obligatoire `RESTRICT` ; retrait d'un produit par `active = false` plutôt que suppression — ADR 0004 (2026-12-02).
- Choix de l'utilisatrice pour le modèle (2026-12-02) : classement par entité `Category` (plutôt qu'enum ou rien) ; **compte obligatoire** pour commander (`Order.user` NOT NULL) ; **pas d'adresse de livraison** pour l'instant (avec l'expédition, « Plus tard ») ; **pas de caractéristiques supplémentaires** sur `Product` (marque, modèle, dimensions : dans la description).

## Points ouverts

- `curl` lancé depuis le shell WSL renvoie `000` sur les ports publiés (8000/8080/8025), alors que tout répond depuis Windows : anomalie d'environnement WSL/Docker à surveiller.
- **Liste des catégories** de pianos : **à définir** par l'utilisatrice, ne pas inventer. L'entité `Category` est décidée (2026-12-02), mais `Product.category` est obligatoire : la liste bloque les fixtures de l'étape 5.
- Images des commandes passées : Vich a `delete_on_update` / `delete_on_remove` à `true`, donc remplacer ou supprimer l'image d'un produit casse `OrderItem.productImage`. À trancher à l'étape 9 ou 11 (désactiver ces options, ou image de remplacement).
- Taille maximale des images produits (`Assert\Image` 5M, jpeg/png/webp) : à valider par `auditeur-securite`.
