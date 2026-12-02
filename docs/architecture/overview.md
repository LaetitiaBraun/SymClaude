# Architecture : vue d'ensemble

[Retour à l'accueil](../../README.md)

Ce document décrit l'architecture du sandbox e-commerce. Chaque élément est marqué selon son état réel dans le dépôt :

- **En place** : présent dans le code ou la configuration (vérifié).
- **Prévu (étape N)** : décrit dans `CLAUDE.md` ou `PLAN.md`, mais pas encore implémenté. Le numéro renvoie à l'étape correspondante de `PLAN.md`.
- **À définir** : décision non prise, à ne pas figer dans le code.

Les versions proviennent de `composer.lock` (sauf mention contraire).

## 1. Objet du projet

Plateforme e-commerce factice (sandbox et démonstrateur technique) qui présente des **pianos**, c'est-à-dire la famille des instruments à clavier et à cordes frappées. Public cible : passionnés de musique et de piano.

- Code de qualité production : architecture propre, typage strict, transactions ACID.
- Processus externes lourds simulés : **paiement**, **expédition**, **emails**. Le paiement est factice par défaut ; les emails sont capturés par Mailpit.
- Langue : le projet est en français (code, commentaires, commits, documentation). Traductions prévues ultérieurement en **anglais** et **japonais** (Symfony Translation, `PLAN.md` « Plus tard »).

## 2. Vue d'ensemble technique

```mermaid
flowchart LR
    Nav["Navigateur"] -->|HTTP :8000| Nginx["nginx<br/>(sert public/, fichiers statiques)"]
    Nginx -->|FastCGI php:9000| PHP["php : PHP-FPM 8.5<br/>Symfony 7.4"]
    PHP -->|DATABASE_URL| DB[("database<br/>MariaDB 11.4")]
    PHP -->|MAILER_DSN smtp://mailer:1025| Mail["mailer<br/>Mailpit (UI :8025)"]
    PHP -->|écrit les images| Up["public/uploads/products/"]
    Nginx -->|lit en direct| Up
    Nav -.->|UI :8080| PMA["phpmyadmin"]
    PMA -.-> DB
```

- Nginx ne contient pas de PHP : il transmet les scripts à PHP-FPM. Le code est monté dans les deux conteneurs.
- Les images produits sont stockées sur le disque (`public/uploads/products/`), seul leur nom est en base.
- Les détails d'infrastructure (services, ports, variables, volumes, commandes) sont dans [docker-setup.md](../devops/docker-setup.md) : ce document ne les répète pas.
- Déploiement de préproduction sur VPS : prévu (étape 13), [vps-preprod.md](../devops/vps-preprod.md) à rédiger.
- CI GitHub Actions : prévue (étape 13), [github-actions.md](../devops/github-actions.md) à rédiger.

## 3. Stack applicative

| Composant | Version (source) | Rôle | État |
|-----------|------------------|------|------|
| PHP | `>= 8.5` (`composer.json`), image `php:8.5-fpm` | Langage. `declare(strict_types=1);` dans chaque fichier PHP | En place |
| Symfony (framework, console, etc.) | 7.4 LTS, `symfony/framework-bundle` v7.4.24 (lock) | Squelette `--webapp` | En place |
| Doctrine ORM | `doctrine/orm` 3.8.0, `doctrine/doctrine-bundle` 3.4.2 | Persistance (MariaDB), mapping par attributs | En place (5 entités) |
| Doctrine Migrations | `doctrine/doctrine-migrations-bundle` ^4.0 | Migrations obligatoires | En place (1 migration : `Version20261202093723`) |
| AssetMapper | `symfony/asset-mapper` v7.4.24 | Assets sans Node.js ni Webpack | En place (`assets/`, `importmap.php`) |
| Stimulus | `symfony/stimulus-bundle` v3.8.0 | Contrôleurs JS (dépendance des UX) | En place |
| UX Turbo | `symfony/ux-turbo` v3.8.0 | Navigation sans rechargement | En place (configuré) |
| UX Twig Component | `symfony/ux-twig-component` v3.8.0 | Composants Twig (`App\Twig\Components`) | En place (configuré, aucun composant) |
| UX Live Component | `symfony/ux-live-component` v3.8.1 | `CartLiveComponent`, `AddToCartButtonComponent` | En place (aucun composant) |
| VichUploaderBundle | `vich/uploader-bundle` v3.0.0 | Upload des images produits | En place (mapping `products`, utilisé par `Product::$imageFile`) |
| LiipImagineBundle | `liip/imagine-bundle` 2.19.0 | Miniatures (driver GD) | En place (filtres `product_thumb`, `product_card`, `product_detail` 900×675) |
| EasyAdmin | `easycorp/easyadmin-bundle` v5.10.4 | Back-office | En place (aucun dashboard ni CRUD) |
| Symfony Workflow | `symfony/workflow` v7.4.24 | Machine à états `order_process` | Installé, non configuré (`workflows: null`) |
| Symfony Clock | `symfony/clock` v7.4.21 | Dates des entités (`Clock::get()->now()`), horloge simulable en test | En place |
| Messenger / Doctrine Messenger | `symfony/doctrine-messenger` v7.4.24 | Transport `async` configuré (`MESSENGER_TRANSPORT_DSN`), table `messenger_messages` | En place (aucun message) |
| Mailer | `symfony/mailer` v7.4.24 | Envoi d'emails vers Mailpit | En place (`MAILER_DSN`) |
| Symfony UID | `symfony/uid` v7.4.21 | Identifiants `UuidV7` | En place (dans les 5 entités) |
| Fixtures | `doctrine/doctrine-fixtures-bundle` 4.3.1 (dev/test) | Chargement des données de démo | En place (`AppFixtures` charge `AppStory`) |
| Foundry | `zenstruck/foundry` v2.17.1 (dev/test) | Factories et stories de démo | En place (3 factories, `AppStory` : 1 catégorie, 12 pianos, 3 comptes de dev) |
| PHPUnit | `phpunit/phpunit` ^13.4 (dev) | Tests | En place (46 tests : unitaires, intégration de la story, fonctionnels du catalogue ; base `app_test`) |

Les paquets `symfony/security-bundle`, `symfony/form`, `symfony/validator` et `symfony/mailer` sont installés. L'authentification (étape 7) n'est pas encore configurée : `security.yaml` est celui de la recette par défaut : fournisseur `users_in_memory` vide (`memory: null`) et aucune règle d'accès active.

Version du noyau : `bin/console about` affiche Symfony **7.4.25**, la version de `symfony/http-kernel`. Les autres composants peuvent avoir un numéro de correctif différent (`framework-bundle` v7.4.24) : c'est normal.

## 4. Organisation du code

### Ce qui existe

| Chemin | Contenu | État |
|--------|---------|------|
| `src/Kernel.php` | Noyau Symfony | En place |
| `src/Controller/CatalogueController.php` | Catalogue public : `app_catalogue` (`/`, liste paginée des produits actifs, tri par nom) et `app_piano_detail` (`/piano/{uuid}`, 404 si inactif) | En place (étape 6) |
| `src/Dto/CatalogueQuery.php` | DTO `readonly` validé du paramètre `page` (`#[MapQueryString]`) | En place (étape 6) |
| `src/Twig/PriceExtension.php` | Filtre Twig `prix` : centimes → « 16 500,00 € », calcul entier, sans float | En place (étape 6) |
| `src/Entity/` | 5 entités : `Category`, `Order`, `OrderItem`, `Product`, `User` | En place (étape 4) |
| `src/Repository/` | 4 repositories Doctrine : `CategoryRepository`, `OrderRepository`, `ProductRepository`, `UserRepository`. Aucun pour `OrderItem` | En place (étape 4) |
| `src/Enum/OrderStatus.php` | `BackedEnum` des états de commande (`cart` à `refunded`) | En place (étape 4) |
| `src/DataFixtures/AppFixtures.php` | Fixtures Doctrine, charge `AppStory` ; `ProductImageGenerator` (images GD de démo) à côté | En place |
| `src/Story/AppStory.php` | Story Foundry de démo (catégorie « Pianos à queue », 12 produits, admin + 2 clients, purge des images) | En place |
| `templates/base.html.twig`, `templates/catalogue/`, `templates/bundles/TwigBundle/Exception/error404.html.twig` | Layout « Maison Clavier » (fr, messages flash, aucun CDN), pages liste et détail, page 404 | En place (étape 6) |
| `assets/styles/app.css` | CSS maison : variables, mode sombre, grille responsive, focus visible | En place (étape 6) |
| `assets/` | `app.js`, `controllers/`, `styles/` | En place |
| `migrations/` | 1 migration (`Version20261202093723`) : tables `app_user`, `category`, `customer_order`, `order_item`, `product`, `messenger_messages` | En place (étape 4) |
| `public/uploads/products/` | Dossier des images produits | En place |
| `tests/` | `Unit/Entity/`, `Unit/Twig/`, `Integration/` (story), `Functional/` (catalogue) ; base de test `app_test` | En place |
| `tests/Unit/Entity/` | 20 tests unitaires des entités (`CategoryTest`, `OrderTest`, `OrderItemTest`, `ProductTest`, `UserTest`) | En place (étape 4) |

### Ce qui est prévu

Le nom du namespace `App\Service\CartService`, les enums `App\Enum\OrderStatus` et les composants `App\Twig\Components` sont imposés par `CLAUDE.md`. Les autres noms de dossiers ci-dessous sont des **propositions**, à valider avant l'étape concernée.

| Chemin | Contenu prévu | Source | État |
|--------|---------------|--------|------|
| `src/Service/CartService.php` | Panier en session, paires `[productUuid => quantity]` | `CLAUDE.md` §4.2 | Prévu (étape 8) |
| `src/Twig/Components/` | `CartLiveComponent`, `AddToCartButtonComponent` (`#[AsLiveComponent]`) | `CLAUDE.md` §4.2 ; namespace déjà déclaré dans `config/packages/twig_component.yaml` | Prévu (étape 8) |
| `src/Controller/` | Autres contrôleurs maigres, dont `FakePaymentController` | `CLAUDE.md` §4.4, §5 | Prévu (étapes 7, 8, 10) |
| `src/Dto/` | Autres DTOs `readonly` validés (`MapRequestPayload`, `MapQueryString`, `MapEntity`) | Proposition (`CLAUDE.md` §5.2) | Amorcé (`CatalogueQuery`, étape 6) |
| `src/Payment/` | `PaymentGatewayInterface` et implémentation factice | Proposition (`CLAUDE.md` §4.4) | Prévu (étape 10) |
| `src/EventSubscriber/` | Abonné à `workflow.order_process.completed.pay` (stock, email) | `CLAUDE.md` §4.3 | Prévu (étape 10) |
| `src/Factory/` | `CategoryFactory`, `ProductFactory`, `UserFactory` (pas de factory `Order`/`OrderItem`, commandes de démo à l'étape 9) | Convention Foundry | En place (étape 5) |
| `templates/components/` | Gabarits des composants anonymes (répertoire configuré dans `twig_component.yaml`) | `config/packages/twig_component.yaml` | Répertoire absent (à créer avec les composants) |

Aucune règle ne fige encore le nom des dossiers `src/Dto` et `src/Payment` : ce sont des propositions.

## 5. Modèle de données

Résumé. Le schéma détaillé (colonnes, types SQL, index, relations, `onDelete`) est dans [database-schema.md](database-schema.md). Les décisions associées sont dans [decisions/](decisions/).

| Entité (table) | Identifiant | Points clés | État |
|----------------|-------------|-------------|------|
| `Product` (`product`) | UUIDv7 | Nom, prix en centimes, `imageFilename` `VARCHAR(255)`, stock (décrémenté à l'étape 10), `active` (retrait sans suppression, ADR 0004), catégorie obligatoire. Pas de champs supplémentaires prévus (décision du 2026-12-02) | En place (étape 4) |
| `Order` (`customer_order`) | UUIDv7 | Statut géré par le workflow (ADR 0002), total en centimes, compte client obligatoire pour commander (décision du 2026-12-02). Pas d'adresse de livraison pour l'instant | En place (étape 4) |
| `OrderItem` (`order_item`) | UUIDv7 (ADR 0001) | Snapshot immuable (ADR 0003) : `productName`, `productImage`, `unitPriceInCents` copiés au moment de l'achat | En place (étape 4) |
| `User` (`app_user`) | UUIDv7 | Email unique (identifiant de connexion), rôles `ROLE_USER` / `ROLE_ADMIN`, hash du mot de passe | En place (étape 4) ; authentification à l'étape 7 |
| `Category` (`category`) | UUIDv7 (ADR 0001) | Nom unique, gérée dans le back-office (ADR 0004) | En place (étape 4) |
| Liste des catégories | — | **À définir** : nécessaire aux fixtures de l'étape 5 | À définir |

Règles transverses :

- **Identifiants** : UUIDv7 (`Symfony\Component\Uid\UuidV7`) avec le type Doctrine `uuid` pour toutes les entités (ADR 0001).
- **Montants** : entiers en centimes (`int`, ex. `1999` pour 19,99 €). Le type `float` est **interdit** pour les prix, taxes et totaux.
- **Images** : seul le nom de fichier est stocké en base (`imageFilename`, `VARCHAR(255)`). Pas de `BLOB`. Les fichiers sont dans `public/uploads/products/`.
- **Snapshot** : `OrderItem` est une archive immuable, qui copie le nom, l'image et le prix unitaire au moment de l'achat (CLAUDE.md §4.1).
- **Dates** : `\DateTimeImmutable` fournies par `Clock::get()->now()` (`symfony/clock`).

Configuration déjà en place pour ce modèle :

- `config/packages/doctrine.yaml` : mapping par attributs dans `src/Entity`, préfixe `App\Entity`, `underscore` comme naming strategy.
- `config/packages/vich_uploader.yaml` : mapping `products`, `uri_prefix: /uploads/products`, `SmartUniqueNamer`, suppression du fichier à la mise à jour et à la suppression de l'entité.

## 6. Flux principaux (cible)

### 6.1 Panier

- Le panier vit en session via `CartService`, qui utilise `RequestStack::getSession()`. Il ne stocke que `[productUuid => quantity]`.
- L'ajout (`AddToCartButtonComponent`) et l'affichage ou la modification du panier (`CartLiveComponent` : incrément, suppression, sous-total) passent uniquement par les composants Live.
- **Aucun `fetch()` ou AJAX manuel** en JavaScript.

### 6.2 Cycle de commande (workflow `order_process`)

Machine à états `state_machine` nommée `order_process`, avec `App\Enum\OrderStatus` comme `BackedEnum`. Le statut n'est **jamais** modifié directement (`$order->setStatus(...)` est interdit) : seules les transitions sont autorisées.

**Persistance de l'état (décidée, ADR 0002)** :

- Colonne `status` de `Order` en enum (`VARCHAR(32)`, index `IDX_CUSTOMER_ORDER_STATUS`).
- Accès par le `MethodMarkingStore` natif (propriété `marking`) : `Order` expose `getMarking(): OrderStatus` et `setMarking(OrderStatus $marking, array $context = [])`, cette dernière `@internal` et réservée au workflow. Il n'existe pas de `setStatus()`.
- Le constructeur de `Order` fixe `OrderStatus::Cart`. La commande n'est créée qu'à la validation du panier (étape 9), dans une seule transaction avec la transition vers `pending_payment` : le panier reste en session tant qu'il n'est pas validé.

La configuration `order_process` (`config/packages/workflow.yaml`, actuellement `workflows: null`) est prévue à l'étape 9.

`CLAUDE.md` fixe la chaîne `cart` → `pending_payment` → `paid` → `shipped`, la transition `pay` et le passage vers `cancelled` lors de l'abandon au paiement. Les autres noms de transitions sont **à définir à l'étape 9**. L'état `refunded` existe, mais ses transitions d'entrée ne sont pas fixées. L'expédition (`shipped`) et les remboursements (`refunded`) sont rangés dans « Plus tard » de `PLAN.md`.

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : nom à définir (étape 9)
    pending_payment --> paid : pay
    pending_payment --> cancelled : abandon, nom à définir (étape 9)
    paid --> shipped : nom à définir (plus tard)
    note right of paid
        refunded : état prévu,
        transitions d'entrée à définir (plus tard)
    end note
```

Le graphe réel sera vérifiable avec `docker compose exec php php bin/console workflow:dump order_process`, une fois `config/packages/workflow.yaml` complété (actuellement `framework: workflows: null`).

Effets de bord, déclenchés par l'événement `workflow.order_process.completed.pay` via un `EventSubscriber` :

- décrémentation du stock ;
- envoi de l'email de confirmation (visible dans Mailpit).

### 6.3 Paiement factice

- Interface `PaymentGatewayInterface` : les contrôleurs ne dépendent que de cette interface.
- Implémentation par défaut : `FakePaymentController` affiche une page imitant une passerelle bancaire, avec trois actions :
  1. **Simuler succès** : transition `pay`.
  2. **Simuler échec / fonds insuffisants** : retour au checkout avec un message flash.
  3. **Simuler abandon** : transition vers `cancelled`.
- Évolution prévue : passerelle Stripe en mode test via le composant `Webhook` de Symfony (« Plus tard » dans `PLAN.md`), sans modifier les contrôleurs.

### 6.4 Images et médias

- Upload : VichUploaderBundle écrit dans `public/uploads/products/` (namer `SmartUniqueNamer`).
- Miniatures : LiipImagineBundle lit dans `public/uploads/products/` et écrit dans `public/media/cache/` (filtres `product_thumb` 150×150, `product_card` 400×300 et `product_detail` 900×675). Ces fichiers sont servis par Nginx.

## 7. Règles et conventions transverses

- **`declare(strict_types=1);`** en tête de chaque fichier PHP. Exception : les fichiers régénérés automatiquement par Symfony, comme `config/reference.php`, qui perdent toute modification manuelle.
- **Migrations obligatoires** (`make:migration` puis `doctrine:migrations:migrate -n`). Jamais de `doctrine:schema:update --force`.
- **Contrôleurs maigres** : aucune logique métier ni requête Doctrine complexe ; délégation aux services et repositories.
- **Validation des entrées** : DTOs `readonly` avec les attributs `#[MapRequestPayload]`, `#[MapQueryString]`, `#[MapEntity]`, contraintes du composant Validator.
- **Injection** : promotion de propriétés dans le constructeur (`private readonly ...`). `#[Autowire]` ou `#[AutowireIterator]` si nécessaire.
- **Statut de commande** : uniquement via le workflow, jamais de `setStatus()` direct.
- **Langue** : français pour le code (commentaires, messages), la documentation et les commits.
- **Montants** : `int` en centimes, jamais `float`.

Commandes de contrôle (à lancer dans le conteneur `php`) :

```bash
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
docker compose exec php php bin/phpunit
```

## 8. État d'avancement

Source : `PLAN.md`.

| Étape | Contenu | État |
|-------|---------|------|
| 0 | Décisions et préalables (famille d'instruments, public, langues) | Fait |
| 1 | Stack Docker de dev (`compose.yaml`, `docker/`) | Fait |
| 2 | Squelette Symfony 7.4 LTS `--webapp` | Fait |
| 3 | Installation des bundles | Fait |
| 4 | Modèle de données (`Product`, `Order`, `OrderItem`, `User`, `Category`, enum `OrderStatus`) | Fait |
| 5 | Données de démo (factories Foundry, story, images) | Fait |
| 6 | Catalogue public (layout, liste, détail, miniatures) | Fait |
| 7 | Authentification (inscription, connexion, rôles) | Prévu |
| 8 | Panier (`CartService`, composants Live) | Prévu |
| 9 | Commande et workflow `order_process` | Prévu |
| 10 | Paiement factice, `EventSubscriber`, tests fonctionnels | Prévu |
| 11 | Back-office EasyAdmin | Prévu |
| 12 | Qualité, sécurité et documentation | Prévu (`docker-setup.md` et cette page déjà rédigés) |
| 13 | CI GitHub Actions et préproduction VPS | Prévu |

## 9. Documents liés

- [Stack Docker de dev](../devops/docker-setup.md) : services, ports, variables, volumes.
- [Schéma de base de données](database-schema.md) : colonnes, index, relations et contraintes du modèle de l'étape 4.
- Décisions d'architecture (ADR) :
  - [0001 — Identifiants UUIDv7 générés dans le constructeur](decisions/0001-identifiants-uuidv7.md)
  - [0002 — Persistance de l'état du workflow `order_process`](decisions/0002-persistance-etat-workflow-order-process.md)
  - [0003 — `OrderItem`, snapshot immuable](decisions/0003-snapshot-orderitem-immuable.md)
  - [0004 — Catégories et retrait des produits](decisions/0004-categories-et-retrait-des-produits.md)
- [Plan de travail](../../PLAN.md) et [README](../../README.md).
