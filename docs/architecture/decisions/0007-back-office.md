# 0007 — Back-office EasyAdmin

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-04
- **Statut :** acceptée (2026-12-04) — choix de l'utilisatrice du 2026-12-04 intégrés (§ 3, 4, 5, 6) ; points du § 11 tranchés le 2026-12-04 (toutes les recommandations retenues)
- **Auteur :** agent `architecte`
- **Liens :** ADR 0001 (UUIDv7), 0003 (snapshot `OrderItem`), 0004 (catégories, retrait par `active`), 0006 (workflow, `OrderTransitioner`, décrément atomique) ; `PLAN.md` étape 11 ; audit de l'étape 7 (B5 images) et de l'étape 10 (B5 stock)

## Contexte

L'étape 11 de `PLAN.md` ajoute le back-office : tableau de bord, gestion des pianos (avec image Vich), des catégories, des comptes et des commandes (lecture seule et transitions du workflow), réservé à `ROLE_ADMIN`.

État constaté le 2026-12-04 :

- `easycorp/easyadmin-bundle` **v5.10.4** installé (routes `easyadmin.routes` déjà déclarées dans `config/routes/easyadmin.yaml`, ressources dans `public/bundles/easyadmin`) ; aucun contrôleur d'administration n'existe.
- API EasyAdmin 5 vérifiée dans `vendor/` : `#[AdminDashboard(routePath, routeName)]`, `#[AdminRoute(path, name, options)]` sur la classe d'un CRUD (préfixe) et sur ses méthodes publiques (actions personnalisées, routes générées `admin_<crud>_<action>`), `Action::linkToCrudAction()`, `displayIf()`, `askConfirmation()`, `renderAsForm()`. **`renderAsForm()` émet un `<form method="POST">` sans jeton CSRF** : il ne suffit pas pour nos actions sensibles.
- `access_control` `^/admin` → `ROLE_ADMIN` existe. Un `#[IsGranted]` posé sur le `DashboardController` **ne protège pas** les routes des CRUD (leur `_controller` est la classe du CRUD).
- `OrderTransitioner::appliquer()` (transaction, `refresh` `PESSIMISTIC_WRITE`, `can()`, `apply()`) est le seul point de changement d'état après la création (ADR 0006).
- La `state_machine` de Symfony **découpe une transition à plusieurs sources** en autant d'objets `Transition` (une par couple source/cible, vérifié dans `FrameworkExtension` : la définition compte 6 transitions, `refund` en donne deux). Dans un abonné à `completed.refund`, `$event->getTransition()->getFroms()` vaut donc exactement `['paid']` ou `['shipped']`.
- Audit de l'étape 10, B5 : une écriture ORM de `Product.stock` (formulaire d'édition) écrase un décrément concurrent fait par `UPDATE ... WHERE stock >= :q` au `pay`.
- Audit de l'étape 7, B5 : `Assert\Image(maxSize: '5M')` alors que PHP limite `upload_max_filesize` à 2M (`post_max_size` 8M) et que nginx accepte 20m.
- `MoneyType` de Symfony (utilisé par `MoneyField` d'EasyAdmin, même avec `storedAsCents`) convertit par un `float` (`NumberFormatter`, puis `$value *= 100`).

Choix de l'utilisatrice du 2026-12-04 : stock non modifiable dans la fiche, ajustement par variation signée appliquée atomiquement ; transitions `ship`, `refund`, `cancel` par le workflow, en POST protégé par CSRF ; remise en stock au remboursement seulement si la commande n'était pas expédiée ; comptes : liste, détail, rôles et email vérifié uniquement (ni création, ni mot de passe, ni suppression).

## Décision

### 1. Organisation et sécurité d'accès

- `App\Controller\Admin\DashboardController` : `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]` **et** `#[IsGranted('ROLE_ADMIN')]`. Page d'accueil : quelques compteurs (commandes payées à expédier, commandes en attente de paiement, pianos actifs en rupture), liens vers les CRUD, lien « Retour au site ». Titre « Maison Clavier — administration », `Crud::setDateTimeFormat` à la française, locale `fr`.
- Un CRUD par entité, chemins en français fixés par `#[AdminRoute]` sur la classe :

| Contrôleur | Chemin | Nom de route (préfixe) | Pages |
|------------|--------|------------------------|-------|
| `ProductCrudController` | `/admin/pianos` | `admin_piano_` | index, détail, création, édition ; **pas de suppression** ; action « Ajuster le stock » |
| `CategoryCrudController` | `/admin/categories` | `admin_categorie_` | index, création, édition, suppression gardée (§ 7) |
| `OrderCrudController` | `/admin/commandes` | `admin_commande_` | index, détail ; actions « Expédier », « Rembourser », « Annuler » |
| `UserCrudController` | `/admin/comptes` | `admin_compte_` | index, détail ; actions sur le rôle et l'email (§ 6) |

- **Chaque** contrôleur de `src/Controller/Admin/` porte `#[IsGranted('ROLE_ADMIN')]` au niveau de la classe (l'attribut n'est pas hérité d'une classe parente, il est donc répété), en plus de l'`access_control`. Un test d'architecture le vérifie.
- `Action::BATCH_DELETE` désactivé partout ; `Action::DELETE` désactivé sauf sur `Category`.
- **UUIDv7 dans les URL** : EasyAdmin place l'identifiant (RFC 4122, `__toString()` de `Uuid`) dans le paramètre `{entityId}` et le charge par `find()`, que `UuidType` sait convertir depuis une chaîne. Les `#[AdminRoute]` de classe ajoutent `options: ['requirements' => ['entityId' => Requirement::UUID]]` : un identifiant mal formé donne une 404 et non une erreur de conversion (à confirmer par `debug:router`).

### 2. Actions sensibles : page de confirmation et jeton CSRF à état

Toutes les actions qui modifient l'état (ajuster le stock, expédier, rembourser, annuler, accorder ou retirer le rôle administrateur, marquer l'email vérifié) suivent le même schéma, au lieu de `renderAsForm()` (sans jeton) :

1. Bouton EasyAdmin `Action::new(...)->linkToCrudAction('<méthode>')`, affiché seulement si l'action est possible (`displayIf`, par ex. `$orderProcess->can($order, 'ship')`).
2. **GET** sur la méthode personnalisée (`#[AdminRoute(path: '/{entityId}/expedier', name: 'expedier', options: ['methods' => ['GET', 'POST'], ...])]`) : page de confirmation (template `admin/confirmation.html.twig` qui étend `@EasyAdmin/page/content.html.twig`) rappelant l'objet et les conséquences (« irréversible », « le stock sera remis à jour »…), avec un formulaire POST.
3. **POST** sur la même route : jeton CSRF **à état** propre à l'action et à l'entité (`admin_commande_ship_<uuid>`, `admin_stock_<uuid>`, `admin_compte_<action>_<uuid>` : identifiants absents de `stateless_token_ids`), lu par un DTO `#[MapRequestPayload]` (`App\Dto\Admin\ActionAdminData`, `readonly`, champ `_token`) comme `FakePaymentController` ; le formulaire d'ajustement du stock passe par un `FormType` (voir § 3). Puis délégation à un service, message flash, redirection **303** vers la page détail.

Le contrôleur reste maigre : aucune requête, aucune règle métier ; il ne fait que contrôler le jeton, appeler le service et traduire le résultat en message.

### 3. Pianos : formulaire et stock

**Champs** : nom, catégorie (`AssociationField`, obligatoire), description (`TextareaField`), prix (§ 4), actif (`BooleanField`, `renderAsSwitch(false)` : la modification passe par le formulaire), image (§ 8), date de création et de modification en lecture.

**Stock** (décision B5 de l'étape 10) :

- **Création** : champ « Stock initial » (`IntegerField::onlyWhenCreating()`, `PositiveOrZero`, au plus 10 000). Aucune course possible : la ligne n'existe pas encore. Choix retenu plutôt qu'une création à 0 suivie d'un ajustement, qui ferait deux opérations pour un cas courant.
- **Édition** : le stock **n'est pas dans le formulaire** ; il est affiché sur l'index et le détail.
- **Garantie au niveau de l'ORM** : `#[ORM\Column(updatable: false, options: ['default' => 0])]` sur `Product::$stock`. Doctrine n'inclut **jamais** la colonne dans un `UPDATE` (`BasicEntityPersister` ignore les champs `notUpdatable`), même si le champ revenait par erreur dans un formulaire ou si un code appelait `setStock()` sur une entité gérée. Sans cela, la protection reposait sur le seul calcul du changeset (une entité chargée à 5, décrémentée à 4 en base, n'est pas réécrite tant que la propriété n'a pas bougé en mémoire) : exact, mais fragile. **Aucune migration** : l'option n'agit que sur l'ORM (`doctrine:schema:validate` doit rester vert, `make:migration` ne doit rien produire).
- `setStock()` est conservé pour la **valeur initiale** (formulaire de création, fabriques Foundry, fixtures) ; son commentaire indique qu'il est sans effet en base après l'insertion. Un test d'architecture interdit `->setStock(` dans `src/` (hors `src/Entity/Product.php`).
- **Ajustement** : action « Ajuster le stock » (`/admin/pianos/{entityId}/ajuster-stock`, GET + POST). Formulaire `App\Form\Admin\AjustementStockType` (champ `delta` entier signé, `csrf_token_id` `admin_stock_<uuid>`), données dans `App\Dto\Admin\AjustementStockData` (classe mutable, comme `RegistrationData` : le composant Form la remplit) avec `NotNull`, `NotEqualTo(0)`, `Range(-10000, 10000)`. Un formulaire invalide est réaffiché (422) avec ses erreurs. Service `App\Service\Admin\StockAdjuster::ajuster(Product $product, int $delta): ?int` :

```sql
UPDATE product SET stock = stock + :delta
WHERE id = :id AND stock + :delta >= 0 AND stock + :delta <= 2147483647
```

  Une seule instruction, donc atomique et commutative avec le décrément du `pay` et la remise en stock du `refund` (aucune transaction ni verrou nécessaires). Zéro ligne modifiée : refus (« le stock ne peut pas devenir négatif », ou produit supprimé), aucun changement. Sinon le service relit le stock (`SELECT stock`) et le renvoie ; message « Stock de « X » : 3 → 5 ». Chaque ajustement est journalisé (`LoggerInterface`, niveau `info` : administrateur, produit, variation, nouveau stock).

### 4. Prix : saisie en euros, stockage en centimes, sans `float`

`MoneyField` / `MoneyType` sont écartés (conversion par `float`). Type de formulaire `App\Form\Type\PrixEnEurosType` (parent `TextType`, `inputmode="decimal"`) avec le transformateur `App\Form\DataTransformer\EurosEnCentimesTransformer` :

- **saisie → centimes** : retrait des espaces (dont U+00A0 et U+202F), expression `^\d{1,7}(?:[.,]\d{1,2})?$`, puis `(int) $euros * 100 + (int) str_pad($decimales, 2, '0')` — arithmétique entière uniquement ; plafond 9 999 999,99 € (sous le maximum d'un `INT`). Échec : `TransformationFailedException`, message « Saisissez un prix en euros, par exemple 16500 ou 16500,50. » ;
- **centimes → affichage** : `intdiv($c, 100)` et `sprintf('%02d', $c % 100)`, séparateur virgule.

Dans le CRUD : `Field::new('priceInCents', 'Prix (€)')->setFormType(PrixEnEurosType::class)` sur les formulaires ; sur l'index et le détail, `formatValue()` avec `PriceExtension::formatPrice()` (filtre `prix` existant, calcul entier). Contrainte `PositiveOrZero` existante conservée.

### 5. Commandes : lecture seule et transitions

- Index : référence (UUID complet), email de la cliente, statut (libellé `OrderStatus::label()`, filtre par statut), total formaté, date ; tri par date décroissante. Détail : en-tête plus lignes **issues uniquement des colonnes snapshot** (`productName`, `productImage`, `unitPriceInCents`, `quantity`, total de ligne), par un template de champ. Aucune page de création, d'édition ni de suppression.
- Actions « Expédier » (`ship`, `paid` → `shipped`), « Rembourser » (`refund`, `paid`/`shipped` → `refunded`), « Annuler » (`cancel`, `pending_payment` → `cancelled`) : méthodes `expedier`, `rembourser`, `annuler` du CRUD, schéma du § 2, puis `OrderTransitioner::appliquer($order, OrderTransition::…)`. Résultat `false` (état changé entre-temps, double clic) : message « Cette commande a déjà été traitée », sans erreur. **Jamais** de `setMarking()` ni de `setStatus()`.
- Aucune garde de sécurité dans le workflow (ADR 0006 § 1) : le droit est vérifié au point d'entrée (`ROLE_ADMIN`).
- Pas d'email à la cliente pour `ship`, `refund`, `cancel` à cette étape (§ 11).
- Remboursement **sans mouvement d'argent** (paiement factice). L'appel à une future méthode `PaymentGatewayInterface::refund()` viendra avec Stripe (« Plus tard ») ; le contrôleur n'aura pas à changer, l'appel se fera dans un service ou un abonné.

> **Renvoi (2026-12-13) :** l'[ADR 0012](0012-expedition-simulee-et-remboursement.md) (acceptée le 2026-12-13, étape 16 de `PLAN.md`) ajoute les emails à la cliente pour `ship`, `refund` et `cancel` (§ 4), `PaymentGatewayInterface::refund()` avec la passerelle simulée et un service de remboursement appelé par le back-office (§ 3 et § 7), ainsi que les données d'expédition simulée (§ 2).

**Remise en stock au remboursement** (choix de l'utilisatrice) : abonné `App\EventSubscriber\OrderRefundedSubscriber`, `#[AsEventListener(event: 'workflow.order_process.completed.refund')]` :

- agit **seulement si** `OrderStatus::Paid->value` figure dans `$event->getTransition()->getFroms()` (marquage d'origine exact, voir Contexte) ; rien depuis `shipped` ;
- ignore le contexte `OrderContext::SANS_EFFETS` (fabriques), comme `OrderPaidSubscriber` ;
- pour chaque ligne, triée par identifiant de produit (même ordre de verrouillage que le `pay`, contre les interblocages) : `UPDATE product SET stock = stock + :q WHERE id = :id` par la connexion DBAL ;
- s'exécute **dans la transaction d'`OrderTransitioner`** : une erreur SQL annule le remboursement entier ; le verrou pessimiste de la commande garantit une seule remise en stock (un second clic voit `refunded` et `can()` répond non) ;
- **produit supprimé** (`OrderItem::getProduct()` nul, lien `SET NULL`) ou supprimé entre-temps (zéro ligne modifiée) : la ligne est **ignorée** et journalisée (`warning`), le remboursement n'est pas bloqué (il n'y a plus de fiche où remettre le stock) ; la page de confirmation l'annonce à l'avance (« 1 article ne sera pas remis en stock : produit supprimé ») ;
- **produit désactivé** : le stock est **remis quand même** (il décrit l'inventaire physique ; `active` ne règle que la visibilité au catalogue). Le piano ne redevient pas visible pour autant.

### 6. Comptes

- Index et détail : email, date d'inscription, rôle (« Administrateur » / « Client »), email vérifié, nombre de commandes (détail). **Aucun** formulaire EasyAdmin (`NEW`, `EDIT`, `DELETE`, `BATCH_DELETE` désactivés) : pas de mot de passe ni d'email modifiable par ce biais.
- Trois actions (schéma du § 2), service `App\Service\Admin\AdministrationComptes` :
  - « Accorder le rôle administrateur » — seulement pour un compte à l'email vérifié ;
  - « Retirer le rôle administrateur » ;
  - « Marquer l'email comme vérifié » (`User::markAsVerified()`, sens unique, voir § 11).
- Méthodes métier sur `User` : `isAdministrateur(): bool`, `accorderRoleAdministrateur(): static`, `retirerRoleAdministrateur(): static` (elles manipulent `roles` ; aucun rôle arbitraire ne peut être saisi).
- **Auto-rétrogradation interdite** : un administrateur ne peut pas retirer son propre rôle (bouton masqué et refus dans le service, comparaison `Uuid::equals()`).
- **Dernier administrateur protégé**, y compris contre deux retraits croisés simultanés : le service ouvre une transaction, verrouille les comptes administrateurs (`SELECT id FROM app_user WHERE JSON_CONTAINS(roles, '"ROLE_ADMIN"') FOR UPDATE`), recompte, refuse s'il ne resterait aucun administrateur, sinon modifie et valide. Le refus se fait par une valeur de retour (enum de résultat), pas par une exception dans `wrapInTransaction()` (qui fermerait l'EntityManager) : transaction gérée par `beginTransaction()` / `commit()` / `rollBack()` de la connexion. La table étant petite, le balayage sous verrou est acceptable.
- Un compte rétrogradé perd l'accès dès sa requête suivante : Symfony recharge l'utilisateur et le déconnecte quand ses rôles ont changé (`AbstractToken::hasUserChanged()`).
- Chaque action est journalisée (administrateur, compte visé, action).

### 7. Catégories et suppression

- `Category` : nom seul (unicité déjà assurée par `UniqueEntity`).
- Suppression de catégorie : autorisée seulement si aucun piano ne la référence. `deleteEntity()` surchargé : comptage préalable (`ProductRepository::count(['category' => $categorie])`) → message « Cette catégorie contient encore N pianos : réaffectez-les d'abord » ; la violation de clé étrangère (`ForeignKeyConstraintViolationException`, course rare) est aussi interceptée et traduite en message, sans erreur 500.
- **Suppression de piano interdite** dans le back-office : `Action::DELETE` désactivé, le retrait se fait par `active = false` (ADR 0004). La suppression physique reste techniquement possible hors back-office (le lien des lignes de commande passe à `NULL`, le snapshot reste intact).

### 8. Images

- Champ de formulaire `TextField::new('imageFile')->setFormType(VichImageType::class)` (`allow_delete: false`, `download_uri: false`) ; affichage par `ImageField::new('imageFilename')->setBasePath('/uploads/products')` (ou miniature Liip `product_thumb` par un template de champ). Vich `delete_on_update` et `delete_on_remove` **restent à `false`** (ADR 0006 : images des commandes passées).
- Contrainte sur `Product::$imageFile` (point B5 de l'étape 7) :

```php
#[Assert\Image(
    maxSize: '4M',
    mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
    minWidth: 400, minHeight: 300,
    maxWidth: 4000, maxHeight: 4000,
    maxPixels: 16_000_000,
    detectCorrupted: true,
)]
```

  `maxPixels` borne la mémoire de décodage GD par Liip (16 Mpx × 4 octets ≈ 64 Mo, sous le `memory_limit` de 512M du conteneur ; à surveiller en préproduction). Le minimum 400×300 correspond au filtre `product_card`.
- Alignement de la chaîne (la contrainte doit être la plus stricte pour que l'erreur soit un message de formulaire et non un rejet silencieux) : PHP `upload_max_filesize = 5M`, `post_max_size = 8M` (dans `docker/php/conf.d/dev.ini`) ; nginx `client_max_body_size 8m` (au lieu de `20m`). Redémarrage : `docker compose restart php nginx`.

### 9. Schéma, workflow et événements

- **Aucune migration** (l'option `updatable: false` est propre à l'ORM ; aucune colonne ajoutée).
- Graphe `order_process` **inchangé** (`ship`, `refund`, `cancel` existent depuis l'étape 9).
- Nouvel abonné : `OrderRefundedSubscriber` sur `workflow.order_process.completed.refund` (§ 5).

### 10. Invariants préservés

Montants en centimes `int` sans `float`, y compris à la saisie ; UUIDv7 en clé et dans les URL ; snapshot `OrderItem` intouché (le back-office n'affiche que les colonnes snapshot et ne modifie aucune ligne) ; état des commandes modifié **uniquement** par `OrderTransitioner` ; paiement toujours derrière `PaymentGatewayInterface` ; stock modifié uniquement par des requêtes atomiques (`pay`, `refund`, ajustement) ou à l'insertion.

### 11. Points tranchés par l'utilisatrice (2026-12-04)

1. Email vérifié : **sens unique** (« marquer comme vérifié » seulement, aucune annulation).
2. Emails à la cliente lors de l'expédition, du remboursement ou de l'annulation par l'administration : **non à cette étape**, à ajouter avec l'expédition simulée (« Plus tard »).
   > **Renvoi (2026-12-13) :** point levé par l'[ADR 0012](0012-expedition-simulee-et-remboursement.md) § 4 (acceptée le 2026-12-13, étape 16 de `PLAN.md`).
3. Rôle administrateur accordé **seulement à un compte vérifié**.

## Conséquences

- La régression B5 de l'étape 10 est fermée deux fois : par l'absence du champ dans le formulaire et par `updatable: false`. **Trois tests existants** qui modifient le stock d'une entité gérée puis appellent `flush()` (`CartServiceTest` × 2, `CheckoutServiceTest` × 1) doivent passer par une requête SQL (ou `StockAdjuster`) ; les tests qui posent le stock avant `persist()` ne changent pas.
- Après un ajustement par SQL, l'entité éventuellement chargée dans la même requête a un stock périmé en mémoire : sans conséquence (la colonne n'est jamais réécrite) et la redirection 303 recharge la page.
- Les actions sensibles coûtent une page de plus (confirmation), mais disposent toutes d'un vrai jeton CSRF et d'un rappel des conséquences.
- Le remboursement d'une commande non expédiée remet le stock en vente immédiatement si le piano est actif.
- Aucune traçabilité en base des mouvements de stock ni des actions d'administration : seulement les journaux applicatifs.
- La documentation (`docs/architecture/overview.md`) devra présenter le back-office ; `database-schema.md` mentionnera `updatable: false` sur `product.stock`.

## Alternatives écartées

- **`#[ORM\Version]` sur `Product`** (verrou optimiste) : déjà écarté par l'ADR 0006 ; ferait échouer paiements et éditions concurrents et impose une migration.
- **Stock modifiable dans la fiche avec contrôle de la valeur lue** : écarté par l'utilisatrice ; une valeur absolue saisie ne compose pas avec les décréments concurrents, contrairement à une variation.
- **Se fier au seul changeset Doctrine** pour ne pas réécrire le stock : correct aujourd'hui, mais une seule régression (champ remis dans le formulaire, `setStock()` appelé) rouvrirait la faille sans qu'aucun test fonctionnel simple ne la voie.
- **Table de mouvements de stock** (journal en base) : utile pour l'audit, mais schéma et code en plus sans besoin exprimé ; les journaux suffisent pour un sandbox.
- **`Action::renderAsForm()` d'EasyAdmin** pour les transitions : POST sans jeton CSRF.
- **Jeton CSRF sans état** (`submit`) : il repose sur l'en-tête `Origin` et un cookie ; un jeton à état par action et par entité est plus strict pour des actions irréversibles d'administration.
- **Une route générique `/transition/{transition}`** : une méthode par transition est plus lisible, se teste plus simplement et ne demande aucune liste blanche de noms.
- **Deux transitions `refund_paid` / `refund_shipped`** pour connaître la source : inutile, la `state_machine` fournit déjà la source exacte ; on évite de toucher au graphe et aux constantes.
- **Remise en stock dans le contrôleur ou le service d'administration** : elle doit accompagner toute transition `refund`, quelle qu'en soit l'origine (console, futur webhook Stripe), d'où l'abonné.
- **`MoneyField` avec `storedAsCents`** : conversion par `float`.
- **Formulaire d'édition EasyAdmin pour les comptes** (rôles en cases à cocher) : expose `roles` brut (rôles arbitraires, `ROLE_USER` stocké qui fait échouer un `ChoiceType`), et les contrôles « soi-même » et « dernier administrateur » demanderaient de relire les données d'origine dans l'`UnitOfWork`.
- **Suppression de piano dans le back-office** : casse le lien des commandes et les statistiques (ADR 0004) ; la désactivation couvre le besoin.
