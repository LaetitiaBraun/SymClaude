# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02 11:44** — Branche `feature/05/conventions-de-code`. Étapes 0 à 6 de `PLAN.md` terminées ; les étapes 0 à 5 sont committées (étape 5 : `5762663`). **L'étape 6 et la base de test ne sont pas encore committées** à cette heure : en début de session, vérifier `git status` et `git log`. Étape 6 : catalogue « Maison Clavier » (`/` et `/piano/{uuid}`), CSS maison, filtre `prix` ; base de test `app_test` opérationnelle ; 46 tests verts ; `verificateur` OK. Recharger la démo : `docker compose exec php php bin/console doctrine:fixtures:load -n` (vide aussi `public/uploads/products/`). `APP_SECRET` généré le 2026-12-02 dans `.env.local` (non versionné : à régénérer sur un autre poste avec `openssl rand -hex 32`). Stack : `docker compose up -d` depuis WSL ; arrêt propre avant extinction : `docker compose stop` (procédure complète : `docs/devops/docker-setup.md`). **Prochaine étape :** étape 7 (authentification : `dev-symfony` → `auditeur-securite`).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-11-30)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry) — agent `dev-symfony` (2026-12-02)
- [x] Rédiger `docs/devops/docker-setup.md` — agent `redacteur-docs` (2026-12-02)
- [x] Rédiger `docs/architecture/overview.md` — agent `redacteur-docs` (2026-12-02) ; à tenir à jour à chaque étape (badges « En place » / « Prévu »)
- [x] Modèle de données (étape 4) : entités, migration, tests — `architecte` → `dev-symfony` → `migrations` → `testeur` → `verificateur` (2026-12-02)
- [x] Données de démo (étape 5) — `testeur` → `verificateur` (2026-12-02)
- [x] Base de test `app_test` : droits MariaDB pour `app` (script d'init `docker/mariadb/init/` + `GRANT` manuel sur le volume existant) — agent `devops` ; test de la story réactivé (2026-12-02)
- [x] Catalogue public (étape 6) — `dev-symfony` → `testeur` → `verificateur` (2026-12-02)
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
- Données de démo (2026-12-02, choix de l'utilisatrice) : **une seule catégorie, « Pianos à queue »** ; images **générées avec GD** (pas de téléchargement) ; marques fictives ; comptes de dev `admin@example.com` (ROLE_ADMIN), `client1@example.com`, `client2@example.com`, mot de passe `password` (dev uniquement). Technique : Vich n'accepte hors HTTP qu'un `ReplacingFile` (un `File` simple est ignoré) ; `AppFixtures` appelle `AppStory::load()` car `#[AsFixture]` ne joue qu'avec `--group` ; la story vide `public/uploads/products/` (sauf `.gitkeep`) en dev ; pas de commandes de démo avant le workflow (étape 9).
- Catalogue (2026-12-02) : nom du site **« Maison Clavier »** (validé par l'utilisatrice) ; **CSS maison** sans framework ni CDN (choix de l'utilisatrice) ; liste sur `/` (`app_catalogue`, produits actifs triés par nom, 12 par page, `page` validée par le DTO `CatalogueQuery`, 404 hors bornes) ; détail `/piano/{uuid}` (`app_piano_detail`, `MapEntity` + `findActiveById`, 404 si inactif) ; filtre Liip `product_detail` 900×675 ; filtre Twig `prix` en calcul entier.
- Base de test (2026-12-02) : `app_test` (suffixe Doctrine `_test`), droits `app_test%` donnés à `app` par `docker/mariadb/init/01-test-database.sh` (volume vierge) ou `GRANT` manuel (volume existant). Avant de lancer des tests destructifs, vérifier que `SELECT DATABASE()` en `--env=test` renvoie `app_test`. Tests fonctionnels Foundry : appeler `static::createClient()` **avant** toute factory.
- Vérifications par agent (2026-12-02) : préfixer les commandes Docker par `timeout` et interdire les commandes en arrière-plan ou interactives (une vérification est restée bloquée sans compte rendu).
- Choix de l'utilisatrice pour le modèle (2026-12-02) : classement par entité `Category` (plutôt qu'enum ou rien) ; **compte obligatoire** pour commander (`Order.user` NOT NULL) ; **pas d'adresse de livraison** pour l'instant (avec l'expédition, « Plus tard ») ; **pas de caractéristiques supplémentaires** sur `Product` (marque, modèle, dimensions : dans la description).

## Points ouverts

- `curl` lancé depuis le shell WSL renvoie `000` sur les ports publiés (8000/8080/8025), alors que tout répond depuis Windows : anomalie d'environnement WSL/Docker à surveiller.
- Images des commandes passées : Vich a `delete_on_update` / `delete_on_remove` à `true`, donc remplacer ou supprimer l'image d'un produit casse `OrderItem.productImage`. À trancher à l'étape 9 ou 11 (désactiver ces options, ou image de remplacement).
- Taille maximale des images produits (`Assert\Image` 5M, jpeg/png/webp) : à valider par `auditeur-securite`.
- Droits des fichiers (constaté le 2026-12-02) : images uploadées par Vich en `0666` et `public/media/cache` (Liip) en `0777`, alors que l'umask du conteneur php est `0022` (droits fixés par les bundles). Sans risque en dev ; à revoir avant la préproduction (étapes 12-13, `auditeur-securite` puis `devops`).
- URL absolues hors requête HTTP (constaté le 2026-12-02) : en ligne de commande, Liip génère `http://localhost/media/...` sans le port 8000, faute de contexte de routeur. Sans effet sur les pages web. À régler par `framework.router.default_uri` (`http://localhost:8000` en dev) dès qu'il faudra des URL absolues hors HTTP (emails de l'étape 10, Messenger).
