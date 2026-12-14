# Schéma de base de données

[Retour à l'accueil](../../README.md)

Ce document décrit le modèle de données de l'étape 4 de `PLAN.md` (conçu par `architecte` le 2026-12-02). Il est **implémenté** : entités dans `src/Entity/`, migrations `migrations/Version20261202093723.php` (modèle), `Version20261202105655.php` (authentification) `Version20261207091341.php` (`customer_order.paid_at`, étape 13) , `Version20261210095330.php` (traductions et `customer_order.locale`, étape 14) `Version20261211103448.php` (`category.forme` et `category.slug`, étape 15) et `Version20261213091552.php` (expédition, remboursement et annulation de `customer_order`, étape 16), `Version20261214095940.php` (`customer_order.payment_gateway` et `payment_reference`, étape 17), `doctrine:schema:validate` OK à l'origine (2026-12-02). Toute évolution passe par une nouvelle migration et la mise à jour de ce document.

Décisions associées (ADR) :

- [0001 — Identifiants UUIDv7 générés dans le constructeur](decisions/0001-identifiants-uuidv7.md)
- [0002 — Persistance de l'état du workflow `order_process`](decisions/0002-persistance-etat-workflow-order-process.md)
- [0003 — `OrderItem`, snapshot immuable](decisions/0003-snapshot-orderitem-immuable.md)
- [0004 — Catégories et retrait des produits](decisions/0004-categories-et-retrait-des-produits.md)
- [0005 — Propriétés `readonly` des entités et hydratation Doctrine](decisions/0005-readonly-et-hydratation-doctrine.md)
- [0006 — Passage de commande et workflow `order_process`](decisions/0006-commande-et-workflow-order-process.md) (proposée : aucune modification de schéma avec l'option recommandée)
- [0010 — Internationalisation : anglais et japonais](decisions/0010-internationalisation.md) (colonnes de traduction et `customer_order.locale`, migration `Version20261210095330`)
- [0011 — Pianos droits et filtre par catégorie](decisions/0011-pianos-droits-et-filtre-par-categorie.md) (`category.forme` et `category.slug`, migration `Version20261211103448`)
- [0012 — Expédition simulée, remboursement et emails à la cliente](decisions/0012-expedition-simulee-et-remboursement.md) (sept colonnes nullables de `customer_order`, migration `Version20261213091552`)
- [0013 — Passerelle Stripe en mode test](decisions/0013-passerelle-stripe-mode-test.md) (deux colonnes nullables de `customer_order`, migration `Version20261214095940`)

## 1. Conventions transverses

| Sujet | Règle |
|-------|-------|
| SGBD | MariaDB 11.4 (`serverVersion=11.4.0-MariaDB`), `utf8mb4`. Schéma modifié **uniquement par migrations**. |
| Mapping | Attributs Doctrine dans `src/Entity`, stratégie de nommage `underscore` (`priceInCents` devient `price_in_cents`). |
| Identifiants | UUIDv7 pour **toutes** les entités, type Doctrine `uuid` (Symfony Doctrine Bridge). Sur MariaDB, le type est stocké en `BINARY(16)` : la plateforme DBAL ne déclare pas de type GUID natif (`PlatformHelper::hasNativeGuidType()` renvoie `false`). L'identifiant est créé dans le constructeur (`new UuidV7()`), propriété `private Uuid $id` **sans `readonly`** et sans setter (immuable par encapsulation). Voir ADR 0001 et son amendement du 2026-12-02. |
| Montants | `INT` en centimes (`int` PHP), jamais `float` ni `DECIMAL`. Pas de colonne devise : l'euro est implicite. Plafond d'un `INT` signé : 21 474 836,47 €, suffisant pour une commande de pianos. |
| Dates | `DATETIME_IMMUTABLE` (`DATETIME` en SQL), propriétés `\DateTimeImmutable`, valeur fournie par `Symfony\Component\Clock\Clock::get()->now()` (horloge simulable en test). Voir § 4. |
| Booléens | Type Doctrine `boolean` (`TINYINT(1)`). |
| `UNSIGNED` | Non utilisé (portabilité, diffs de migration) : la positivité est garantie par le code (constructeurs, contraintes de validation). |
| Noms de table | Fixés explicitement par `#[ORM\Table(name: ...)]`. `order` est un mot réservé SQL et `user` un nom ambigu : on utilise `customer_order` et `app_user`. |
| Clés étrangères | Toujours nommées par Doctrine ; `onDelete` précisé pour chaque relation (§ 3). Une clé étrangère crée automatiquement son index dans MariaDB. |

## 2. Entités

### 2.1 `User` — table `app_user`

Compte client ou administrateur (authentification en place à l'étape 7). Entité gérée par le back-office : constructeur **sans argument obligatoire** (EasyAdmin instancie avec `new $fqcn()`).

| Propriété | Colonne | Type Doctrine | Type SQL | Null | Contraintes / remarques |
|-----------|---------|---------------|----------|------|-------------------------|
| `id` | `id` | `uuid` | `BINARY(16)` | non | Clé primaire, UUIDv7, immuable par encapsulation (pas de `readonly`, ADR 0001) |
| `email` | `email` | `string(180)` | `VARCHAR(180)` | non | **Unique** (`UNIQ_APP_USER_EMAIL`). Normalisé en minuscules par `setEmail()`. Identifiant de connexion. |
| `roles` | `roles` | `json` | `JSON` (alias `LONGTEXT` + `CHECK json_valid`) | non | Tableau de rôles stockés ; `ROLE_USER` est toujours ajouté par `getRoles()` et n'est pas stocké. `ROLE_ADMIN` est stocké. |
| `password` | `password` | `string(255)` | `VARCHAR(255)` | non | Hash uniquement (hasher `auto`), jamais de mot de passe en clair. |
| `isVerified` | `is_verified` | `boolean` | `TINYINT` | non | Défaut `false`. Passe à `true` (`markAsVerified()`) à la confirmation de l'adresse email. Migration `Version20261202105655`. |
| `createdAt` | `created_at` | `datetime_immutable` | `DATETIME` | non | Fixé dans le constructeur. |

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface` ; `getUserIdentifier()` renvoie l'email. Le fournisseur Doctrine (`app_user_provider`, propriété `email`) et l'inscription sont en place depuis l'étape 7 (voir `config/packages/security.yaml`).

### 2.2 `Category` — table `category`

Classement des pianos, géré dans le back-office (décision de l'utilisatrice du 2026-12-02). **La liste des catégories n'est pas fixée** : aucune valeur n'est prévue dans la migration.

| Propriété | Colonne | Type Doctrine | Type SQL | Null | Contraintes / remarques |
|-----------|---------|---------------|----------|------|-------------------------|
| `id` | `id` | `uuid` | `BINARY(16)` | non | Clé primaire, UUIDv7, immuable par encapsulation (pas de `readonly`, ADR 0001) |
| `name` | `name` | `string(100)` | `VARCHAR(100)` | non | **Unique** (`UNIQ_CATEGORY_NAME`), `NotBlank`, `Length(max: 100)`, `UniqueEntity` |
| `nameEn` | `name_en` | `string(100)` | `VARCHAR(100)` | oui | Nom anglais, facultatif, sans unicité. Repli sur `name` (ADR 0010 § 2). Migration `Version20261210095330`. |
| `nameJa` | `name_ja` | `string(100)` | `VARCHAR(100)` | oui | Nom japonais, facultatif, sans unicité. Repli sur `name`. |
| `forme` | `forme` | `string(16)` + `enumType: FormeDePiano` | `VARCHAR(16)` | non | Défaut `queue`. Valeurs : `queue` (piano à queue) et `droit` (piano droit), enum `App\Enum\FormeDePiano`. Pilote l'image de démo et le son. Migration `Version20261211103448` (étape 15, ADR 0011 § 3). |
| `slug` | `slug` | `string(100)` | `VARCHAR(100)` | non | **Unique** (`UNIQ_CATEGORY_SLUG`). Adresse du filtre du catalogue (`/?categorie=<slug>`). Minuscules ASCII, chiffres et tirets (`Regex`). Posé à la création (calculé depuis le nom français si vide), verrouillé en modification dans le back-office : il ne change pas au renommage. Migration `Version20261211103448` (étape 15, ADR 0011 § 1) : les catégories existantes reçoivent un slug calculé depuis leur nom. |

Pas d'ordre d'affichage : aucun besoin de tri manuel n'est exprimé. Les fiches produit utilisent toujours l'UUID du piano.

### 2.3 `Product` — table `product`

Piano du catalogue. Géré dans le back-office : constructeur sans argument obligatoire.

| Propriété | Colonne | Type Doctrine | Type SQL | Null | Contraintes / remarques |
|-----------|---------|---------------|----------|------|-------------------------|
| `id` | `id` | `uuid` | `BINARY(16)` | non | Clé primaire, UUIDv7, immuable par encapsulation (pas de `readonly`, ADR 0001). Utilisé dans l'URL de la page détail. |
| `name` | `name` | `string(255)` | `VARCHAR(255)` | non | `NotBlank`, `Length(max: 255)`. Non unique (deux modèles peuvent partager un nom commercial). |
| `description` | `description` | `text` | `LONGTEXT` | oui | Texte de la page détail (français). |
| `nameEn` | `name_en` | `string(255)` | `VARCHAR(255)` | oui | Nom anglais, facultatif, repli sur `name`. Ajouté par `Version20261210095330`. |
| `nameJa` | `name_ja` | `string(255)` | `VARCHAR(255)` | oui | Nom japonais, facultatif, repli sur `name`. |
| `descriptionEn` | `description_en` | `text` | `LONGTEXT` | oui | Description anglaise, facultative, repli sur `description`. |
| `descriptionJa` | `description_ja` | `text` | `LONGTEXT` | oui | Description japonaise, facultative, repli sur `description`. |
| `priceInCents` | `price_in_cents` | `integer` | `INT` | non | Centimes, `PositiveOrZero`. |
| `stock` | `stock` | `integer` | `INT` | non | Défaut `0`, `PositiveOrZero`. Mappé avec `updatable: false` (ADR 0007) : voir la note ci-dessous. |
| `active` | `active` | `boolean` | `TINYINT(1)` | non | Défaut `true`. Un produit retiré passe à `false` au lieu d'être supprimé (ADR 0004). Méthode `isActive()`. |
| `imageFilename` | `image_filename` | `string(255)` | `VARCHAR(255)` | oui | Nom du fichier dans `public/uploads/products/`, renseigné par Vich (`fileNameProperty`). Jamais de BLOB. |
| `imageFile` | — | non mappé | — | — | `?File`, `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]`. Contrainte `Image` (types et taille, à valider par `auditeur-securite`). |
| `category` | `category_id` | ManyToOne `Category` | `BINARY(16)` + FK | non | `onDelete: RESTRICT`. PHP : `?Category` (nul seulement avant le premier enregistrement), `NotNull`. |
| `createdAt` | `created_at` | `datetime_immutable` | `DATETIME` | non | Fixé dans le constructeur. |
| `updatedAt` | `updated_at` | `datetime_immutable` | `DATETIME` | non | Mis à jour par `setImageFile()` (obligatoire pour Vich : sans changement d'une colonne mappée, Doctrine ne déclenche pas la mise à jour et l'upload n'est pas traité) et par le callback `#[ORM\PreUpdate]`. |

Pas de marque, de modèle, de dimensions ni d'autres caractéristiques de piano : non décidés, à ne pas inventer (point ouvert).

**Stock : colonne `updatable: false`** (`#[ORM\Column(updatable: false, options: ['default' => 0])]`, ADR 0007). Doctrine n'inclut jamais `stock` dans un `UPDATE` : un formulaire ou un `setStock()` sur une entité déjà gérée ne peut donc pas écraser un décrément concurrent. Conséquences :

- **Valeur initiale seulement** : `setStock()` ne sert qu'à l'insertion (création dans le back-office, fabriques, fixtures). Après l'insertion, il est sans effet en base.
- **Modifications par requête atomique uniquement**, toutes du type `UPDATE product SET stock = stock ± :q WHERE id = :id AND ...` :
  - décrément au paiement (`pay`, étape 10) : `AND stock >= :q` ;
  - remise en stock au remboursement depuis `paid` (étape 11, `OrderRefundedSubscriber`) : `+ :q` ;
  - ajustement par le back-office (étape 11, `StockAdjuster`) : variation signée, `AND stock + :delta >= 0`.
- **Aucune migration** : l'option agit sur l'ORM seul. `doctrine:schema:validate` et `make:migration` ne doivent rien signaler à ce sujet.
- Un test d'architecture interdit `->setStock(` dans `src/`, hors `Product` lui-même.

### 2.4 `Order` — table `customer_order`

Commande. Créée uniquement par le code métier (étape 9), jamais par le back-office (lecture seule et transitions à l'étape 11).

| Propriété | Colonne | Type Doctrine | Type SQL | Null | Contraintes / remarques |
|-----------|---------|---------------|----------|------|-------------------------|
| `id` | `id` | `uuid` | `BINARY(16)` | non | Clé primaire, UUIDv7, immuable par encapsulation (pas de `readonly`, ADR 0001). Sert aussi de référence de commande (pas de numéro lisible pour l'instant). |
| `user` | `user_id` | ManyToOne `User` | `BINARY(16)` + FK | non | `onDelete: RESTRICT` : un compte qui a des commandes ne peut pas être supprimé (archive). |
| `status` | `status` | `string(32)` + `enumType: OrderStatus` | `VARCHAR(32)` | non | État du workflow `order_process`. **Index** `IDX_CUSTOMER_ORDER_STATUS`. Jamais modifié hors du marking store (ADR 0002). |
| `locale` | `locale` | `Langue` (`enumType`) | `VARCHAR(2)` | non | Défaut `'fr'`. Langue de la requête à la création (`fr`, `en`, `ja`, enum `App\Enum\Langue`). Sert au snapshot des lignes et aux emails de la commande ; sans setter, posée par le constructeur. Ajoutée par `Version20261210095330` (les commandes existantes prennent `fr`). |
| `totalInCents` | `total_in_cents` | `integer` | `INT` | non | Défaut `0`. Somme des lignes, recalculée **uniquement** par `addItem()`. Figée dès la sortie de l'état `cart`. |
| `items` | — | OneToMany `OrderItem` (`mappedBy: 'order'`) | — | — | `cascade: ['persist']`, pas d'`orphanRemoval` (les lignes ne sont jamais retirées). `Collection<int, OrderItem>`. |
| `createdAt` | `created_at` | `datetime_immutable` | `DATETIME` | non | Fixé dans le constructeur. |
| `updatedAt` | `updated_at` | `datetime_immutable` | `DATETIME` | non | Mis à jour à chaque transition (dans `setMarking()`) et à chaque ajout de ligne. |
| `paidAt` | `paid_at` | `datetime_immutable` | `DATETIME` | **oui** | Date du passage à `paid`. Posée **une seule fois** par `setMarking()` (si la commande n'en a pas encore une), jamais pour une commande de démo (contexte `sans_effets`), donc nulle tant que la commande n'est pas payée. Sert au quota de la démo : 3 exemplaires par compte sur 24 h glissantes (ADR 0009 § 8). Migration `Version20261207091341` (étape 13). |
| `shippedAt` | `shipped_at` | `DATETIME_IMMUTABLE` | `DATETIME` | **oui** | Date de l'expédition simulée. Posée **une seule fois** par `setMarking(Shipped)`, à partir du contexte `OrderContext::EXPEDITION` (ADR 0012 § 2). Migration `Version20261213091552` (étape 16). |
| `carrier` | `carrier` | `Transporteur` (`enumType`) | `VARCHAR(32)` | **oui** | Transporteur fictif (`App\Enum\Transporteur`, valeur `pianissimo`, « Transports Pianissimo »). Posé avec `shippedAt`. |
| `trackingNumber` | `tracking_number` | `string` | `VARCHAR(20)` | **oui** | Numéro de suivi `PN-XXXX-XXXX-XXXX` (`App\Expedition\NumeroSuiviAleatoire`, 12 caractères de Crockford, tirage aléatoire). **Index unique** `UNIQ_CUSTOMER_ORDER_TRACKING` : plusieurs `NULL` sont admis. |
| `refundedAt` | `refunded_at` | `DATETIME_IMMUTABLE` | `DATETIME` | **oui** | Date du remboursement, posée une seule fois par `setMarking(Refunded)`. |
| `refundReference` | `refund_reference` | `string` | `VARCHAR(64)` | **oui** | Référence renvoyée par `PaymentGatewayInterface::refund()` (passerelle simulée : `SIMU-RB-<uuid de la commande>`). La référence du paiement encaissé est `payment_reference` (§ 2.4, étape 17). |
| `cancelledAt` | `cancelled_at` | `DATETIME_IMMUTABLE` | `DATETIME` | **oui** | Date de l'annulation, posée par `setMarking(Cancelled)`. |
| `cancellationReason` | `cancellation_reason` | `MotifAnnulation` (`enumType`) | `VARCHAR(32)` | **oui** | Motif de l'annulation : `cliente`, `administration`, `rupture_de_stock` ou `expiration`. Obligatoire pour toute annulation (`\LogicException` sinon). |
| `paymentGateway` | `payment_gateway` | `Passerelle` (`enumType`) | `VARCHAR(16)` | **oui** | Passerelle qui a encaissé : `fake` ou `stripe` (`App\Payment\Passerelle`). Posée une seule fois par `setMarking(Paid)` depuis le contexte de paiement (ADR 0013 § 6). Nulle pour les commandes payées avant l'étape 17 et les commandes de démo, considérées comme simulées. Migration `Version20261214095940` (étape 17). |
| `paymentReference` | `payment_reference` | `string` | `VARCHAR(255)` | **oui** | Référence du paiement : identifiant du PaymentIntent Stripe (`pi_…`) ou `SIMU-PAY-<uuid de la commande>` en simulation. Posée avec `paymentGateway`. **Index unique** `UNIQ_CUSTOMER_ORDER_PAYMENT_REFERENCE`. |

Volontairement absent : adresse de livraison (ADR 0012 § 1 : aucune adresse dans cette démo), numéro de commande lisible, frais de port, taxes détaillées, remboursement partiel (le remboursement est toujours total). La date de paiement `paidAt` existe depuis l'étape 13 (quota de la démo) ; les dates d'expédition, de remboursement et d'annulation depuis l'étape 16 ; la passerelle et la référence de paiement depuis l'étape 17.

### 2.5 `OrderItem` — table `order_item`

Ligne de commande : **archive immuable** (snapshot), voir ADR 0003. Créée seulement par `Order::addItem()`.

| Propriété | Colonne | Type Doctrine | Type SQL | Null | Contraintes / remarques |
|-----------|---------|---------------|----------|------|-------------------------|
| `id` | `id` | `uuid` | `BINARY(16)` | non | Clé primaire, UUIDv7, immuable par encapsulation (pas de `readonly`, ADR 0001) |
| `order` | `order_id` | ManyToOne `Order` (`inversedBy: 'items'`) | `BINARY(16)` + FK | non | `onDelete: CASCADE`. Immuable par encapsulation, sans `readonly` (ADR 0005). |
| `product` | `product_id` | ManyToOne `Product` | `BINARY(16)` + FK | **oui** | `onDelete: SET NULL`. Lien de navigation seulement (fiche produit, statistiques) : l'affichage de la ligne n'en dépend jamais. Immuable par encapsulation, sans `readonly` (ADR 0005) : passe à `null` si le produit est supprimé. |
| `productName` | `product_name` | `string(255)` | `VARCHAR(255)` | non | Copie de `Product::name` à l'achat. `readonly`. |
| `productImage` | `product_image` | `string(255)` | `VARCHAR(255)` | oui | Copie de `Product::imageFilename` à l'achat (nul si le produit n'avait pas d'image). `readonly`. |
| `unitPriceInCents` | `unit_price_in_cents` | `integer` | `INT` | non | Copie de `Product::priceInCents` à l'achat. `readonly`. |
| `quantity` | `quantity` | `integer` | `INT` | non | Au moins 1 (contrôlé dans le constructeur). `readonly`. |

Le total de ligne n'est **pas stocké** : `getLineTotalInCents()` renvoie `unitPriceInCents * quantity`, deux valeurs immuables. Contrainte d'unicité `UNIQ_ORDER_ITEM_ORDER_PRODUCT` sur (`order_id`, `product_id`) : un produit apparaît au plus une fois par commande (le panier en session agrège déjà les quantités par produit). MariaDB accepte plusieurs `NULL` dans un index unique : les lignes dont le produit a été supprimé ne se bloquent pas entre elles.

### 2.6 Enum `App\Enum\OrderStatus`

`enum OrderStatus: string` — les valeurs sont les noms de places du workflow.

| Cas | Valeur |
|-----|--------|
| `Cart` | `cart` |
| `PendingPayment` | `pending_payment` |
| `Paid` | `paid` |
| `Shipped` | `shipped` |
| `Cancelled` | `cancelled` |
| `Refunded` | `refunded` |

Aucune logique de transition dans l'enum : elle relève du workflow (étape 9, ADR 0006). Le libellé d'affichage se traduit par `App\Enum\OrderStatus::trans(TranslatorInterface $translator, ?string $locale = null)` (clés `commande.statut.*`, étape 14).

### 2.7 `ResetPasswordRequest` — table `reset_password_request`

Demande de réinitialisation du mot de passe (étape 7, bundle `symfonycasts/reset-password-bundle`). Créée par `PasswordResetService`. Migration `Version20261202105655`.

| Propriété | Colonne | Type Doctrine | Type SQL | Null | Contraintes / remarques |
|-----------|---------|---------------|----------|------|-------------------------|
| `id` | `id` | `uuid` | `BINARY(16)` | non | Clé primaire, UUIDv7, sans `readonly` (ADR 0001 et 0005) |
| `user` | `user_id` | ManyToOne `User` | `BINARY(16)` + FK | non | `ON DELETE CASCADE` : les demandes disparaissent avec le compte. Index `IDX_7CE748AA76ED395`. |
| `selector` | `selector` | `string(20)` | `VARCHAR(20)` | non | Index `IDX_RESET_PASSWORD_SELECTOR`. Partie du jeton visible pour retrouver la demande. |
| `hashedToken` | `hashed_token` | `string(100)` | `VARCHAR(100)` | non | Haché : le jeton en clair n'est jamais stocké. |
| `requestedAt` | `requested_at` | `datetime` | `DATETIME` | non | Date de la demande. |
| `expiresAt` | `expires_at` | `datetime` | `DATETIME` | non | Date d'expiration du jeton. |

## 3. Relations

| Relation | Cardinalité | Côté propriétaire | Inverse | `nullable` | `onDelete` | Justification |
|----------|-------------|-------------------|---------|------------|------------|---------------|
| `Product.category` → `Category` | N:1 | `Product` | aucun | non | `RESTRICT` | Une catégorie qui contient des produits ne peut pas être supprimée par erreur. |
| `Order.user` → `User` | N:1 | `Order` | aucun | non | `RESTRICT` | Les commandes sont une archive : on ne supprime pas un client qui a commandé. |
| `OrderItem.order` → `Order` | N:1 | `OrderItem` | `Order.items` | non | `CASCADE` | Une ligne n'existe pas sans sa commande. |
| `OrderItem.product` → `Product` | N:1 | `OrderItem` | aucun | oui | `SET NULL` | Le snapshot survit à la suppression du produit. En pratique on retire un produit par `active = false` (ADR 0004). |
| `ResetPasswordRequest.user` → `User` | N:1 | `ResetPasswordRequest` | aucun | non | `CASCADE` | Une demande de réinitialisation n'a pas de sens sans son compte. |

Les relations inverses non listées (`Category.products`, `User.orders`) ne sont pas mappées : elles ne servent à aucun cas d'usage actuel et se remplacent par des requêtes de repository.

## 4. Gestion des dates

- Toutes les dates sont des `\DateTimeImmutable` ; aucune n'est modifiée en place.
- Valeur obtenue par `Clock::get()->now()` (`symfony/clock` v7.4.21, déclaré explicitement dans `composer.json` en `7.4.*`). Les tests peuvent figer l'heure avec `ClockSensitiveTrait::mockTime()`.
- `createdAt` est fixé dans le constructeur de chaque entité (sauf `Category` et `OrderItem`, qui n'en ont pas : `OrderItem` hérite de la date de sa commande).
- Les propriétés `createdAt` ne sont **pas** `readonly` (immuables par encapsulation, sans setter) : `EntityManager::refresh()` échouerait, Doctrine réhydratant chaque date avec une nouvelle instance. Règle générale : pas de `readonly` sur une propriété mappée de type objet (identifiant, date, association) ; `readonly` réservé aux scalaires. Voir ADR 0005.
- `updatedAt` est mis à jour **explicitement** par les méthodes métier (`Order::setMarking()`, `Order::addItem()`, `Product::setImageFile()`), plus un callback `#[ORM\PreUpdate]` sur `Product` pour les modifications faites par le back-office. L'UnitOfWork de Doctrine ORM 3.8 recalcule le changeset après `preUpdate` (`recomputeSingleEntityChangeSet`), la valeur modifiée est donc bien enregistrée.
- Pas d'extension tierce (Gedmo Timestampable) : une dépendance de plus pour deux champs.

## 5. Index et contraintes d'unicité

| Table | Nom | Colonnes | Type | Raison |
|-------|-----|----------|------|--------|
| `app_user` | `UNIQ_APP_USER_EMAIL` | `email` | unique | Identifiant de connexion |
| `reset_password_request` | `IDX_RESET_PASSWORD_SELECTOR` | `selector` | index | Recherche de la demande à partir du jeton |
| `category` | `UNIQ_CATEGORY_NAME` | `name` | unique | Pas de doublon dans le back-office |
| `category` | `UNIQ_CATEGORY_SLUG` | `slug` | unique | Adresse stable du filtre du catalogue (étape 15) |
| `customer_order` | `IDX_CUSTOMER_ORDER_STATUS` | `status` | index | Filtres du back-office et traitements par état ; sert aussi aux commandes d'expiration (`app:commandes:expirer`) |
| `customer_order` | `UNIQ_CUSTOMER_ORDER_TRACKING` | `tracking_number` | unique | Numéro de suivi unique (étape 16) ; plusieurs `NULL` admis |
| `customer_order` | `UNIQ_CUSTOMER_ORDER_PAYMENT_REFERENCE` | `payment_reference` | unique | Une référence de paiement ne sert qu'à une commande (étape 17) ; plusieurs `NULL` admis |
| `order_item` | `UNIQ_ORDER_ITEM_ORDER_PRODUCT` | `order_id`, `product_id` | unique | Un produit par ligne et par commande |
| toutes | index de clé étrangère | `category_id`, `user_id`, `order_id`, `product_id` | index | Créés automatiquement |

Le tri chronologique des commandes peut se faire sur `id` (UUIDv7 ordonné dans le temps) : pas d'index sur `created_at` pour l'instant.

Requête du quota de démo (`QuotaDemoService`, étape 13) : `WHERE o.user_id = ? AND o.paid_at IS NOT NULL AND o.paid_at >= ?`, avec jointure sur `order_item`. Elle passe par l'index de clé étrangère `user_id` ; pas d'index sur `paid_at`, le volume par compte étant faible.

## 6. Diagramme

```mermaid
erDiagram
    APP_USER ||--o{ CUSTOMER_ORDER : "passe"
    APP_USER ||--o{ RESET_PASSWORD_REQUEST : "demande (CASCADE)"
    CATEGORY ||--o{ PRODUCT : "classe"
    CUSTOMER_ORDER ||--|{ ORDER_ITEM : "contient"
    PRODUCT |o--o{ ORDER_ITEM : "référencé par (SET NULL)"

    APP_USER {
        binary16 id PK "UUIDv7"
        varchar180 email UK
        json roles
        varchar255 password
        tinyint is_verified
        datetime created_at
    }
    RESET_PASSWORD_REQUEST {
        binary16 id PK "UUIDv7"
        binary16 user_id FK
        varchar20 selector
        varchar100 hashed_token
        datetime requested_at
        datetime expires_at
    }
    CATEGORY {
        binary16 id PK "UUIDv7"
        varchar100 name UK
        varchar100 name_en "nullable"
        varchar100 name_ja "nullable"
        varchar100 slug UK
        varchar16 forme "queue ou droit"
    }
    PRODUCT {
        binary16 id PK "UUIDv7"
        binary16 category_id FK
        varchar255 name
        longtext description "nullable"
        varchar255 name_en "nullable"
        varchar255 name_ja "nullable"
        longtext description_en "nullable"
        longtext description_ja "nullable"
        int price_in_cents
        int stock
        tinyint active
        varchar255 image_filename "nullable"
        datetime created_at
        datetime updated_at
    }
    CUSTOMER_ORDER {
        binary16 id PK "UUIDv7"
        binary16 user_id FK
        varchar32 status "OrderStatus"
        varchar2 locale "fr, en ou ja"
        int total_in_cents
        datetime paid_at "nullable, posée au passage à paid"
        datetime shipped_at "nullable (étape 16)"
        varchar32 carrier "nullable, Transporteur (étape 16)"
        varchar20 tracking_number "nullable, unique (étape 16)"
        datetime refunded_at "nullable (étape 16)"
        varchar64 refund_reference "nullable (étape 16)"
        datetime cancelled_at "nullable (étape 16)"
        varchar32 cancellation_reason "nullable, MotifAnnulation (étape 16)"
        datetime created_at
        datetime updated_at
    }
    ORDER_ITEM {
        binary16 id PK "UUIDv7"
        binary16 order_id FK
        binary16 product_id FK "nullable"
        varchar255 product_name "snapshot"
        varchar255 product_image "snapshot, nullable"
        int unit_price_in_cents "snapshot"
        int quantity
    }
```

Étape 15 (ADR 0011) : `category.forme` (défaut `queue`, donc les catégories existantes restent des pianos à queue) et `category.slug` (unique, `NOT NULL` après remplissage par la migration). Aucune autre table ni colonne touchée. La migration ajoute les colonnes avant de les rendre obligatoires : pas de réécriture de données hors slug.

Étape 14 (ADR 0010) : aucun index ni contrainte nouvelle. Les colonnes de traduction sont nullables et sans unicité ; `customer_order.locale` a un défaut `'fr'`, donc la migration ne réécrit aucune donnée existante et reste compatible avec une bascule (ADR 0009). Le français (`name`, `description`) reste la seule source obligatoire.

## 7. Points de vigilance pour les étapes suivantes

- **Images des commandes passées** (résolu) : `config/packages/vich_uploader.yaml` a `delete_on_update: false` et `delete_on_remove: false` (ADR 0006) ; les fichiers orphelins sont acceptés, `OrderItem.productImage` garde donc un fichier existant.
- **Décrémentation du stock** (étape 10, en place) : par une requête atomique (`UPDATE ... SET stock = stock - :q WHERE id = :id AND stock >= :q`) dans la transaction du paiement, plutôt qu'un `setStock()` en mémoire, pour éviter les ventes concurrentes au-delà du stock. Voir la note de `Product` (§2.3).
- **Date de paiement** (étape 13) : `paid_at` n'est pas reprise pour les commandes existant avant `Version20261207091341` (aucune reprise de données) ; les commandes de démo, posées avec le contexte `sans_effets`, n'en ont pas, ce qui est voulu : elles n'entrent pas dans le quota.
- **Expédition, remboursement et annulation** (étape 16, ADR 0012) : sept colonnes nullables, sans remplissage ; les commandes antérieures à `Version20261213091552` gardent `NULL` partout. Toutes sont posées par `Order::setMarking()` à partir du contexte du workflow, une seule fois, jamais par un setter. Pas de nouvel index hormis l'unique sur `tracking_number`.
- **Création de la commande** (étape 9) : voir ADR 0002 (état initial `cart`, passage à `pending_payment` dans la même transaction) et ADR 0006 (service `CheckoutService`, empreinte du panier, verrou pessimiste sur `customer_order` pour les transitions de l'étape 10). Avec l'option recommandée (pas de réservation de stock), **aucune colonne ni index nouveau** : l'historique d'une cliente (`WHERE user_id = ? ORDER BY id DESC`) est servi par l'index de clé étrangère `user_id`, qui contient implicitement la clé primaire. Si la réservation « douce » (option C de l'ADR 0006) est retenue, prévoir un index (`status`, `created_at`) pour l'expiration.
