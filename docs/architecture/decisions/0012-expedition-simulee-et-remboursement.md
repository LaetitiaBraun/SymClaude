# 0012 — Expédition simulée, remboursement par la passerelle et emails à la cliente

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-13
- **Statut :** acceptée le 2026-12-13 (toutes les recommandations du § 13 retenues par l'utilisatrice, délai d'expiration de 24 heures)
- **Auteur :** agent `architecte`
- **Liens :** ADR 0002 (persistance de l'état, `MethodMarkingStore`), 0003 (snapshot `OrderItem`), 0005 (`readonly` et hydratation), 0006 (workflow `order_process`, verrou pessimiste, expiration reportée), 0007 (back-office, § 5 et § 11 : pas d'email à la cliente « à cette étape »), 0008 (CSP), 0009 (préproduction : emails asynchrones, quota, crontab), 0010 (internationalisation : `customer_order.locale`, `LocaleSwitcher`) ; `PLAN.md`, « Plus tard » ; `.claude/MEMORY.md` (choix du 2026-12-02 : pas d'adresse de livraison « pour l'instant, avec l'expédition »)

## Contexte

`PLAN.md` (« Plus tard ») : « Expédition simulée et remboursement réel par la passerelle (`PaymentGatewayInterface::refund()`), avec emails à la cliente. Les transitions `ship`, `refund` et `cancel` sont déjà déclenchables depuis le back-office (étape 11). »

État constaté dans le dépôt le 2026-12-13 (branche `main`) :

- **Workflow** (`config/packages/workflow.yaml`) : `state_machine` `order_process`, places `App\Enum\OrderStatus::*` (`cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`), transitions `checkout`, `pay`, `cancel` (depuis `pending_payment` seulement), `ship` (`paid` → `shipped`), `refund` (`paid` ou `shipped` → `refunded`, découpée en deux transitions par la `state_machine`). Marking store `method` sur `Order::getMarking()` / `setMarking(OrderStatus, array $context)` ; `setMarking()` pose déjà `paidAt` une seule fois, sauf contexte `OrderContext::SANS_EFFETS`.
- **`OrderTransitioner::appliquer(Order, string)`** : seul point de changement d'état après la création ; `wrapInTransaction()`, `refresh(PESSIMISTIC_WRITE)`, `can()`, `apply()` ; **aucun contexte transmis** au workflow.
- **Abonnés** : `OrderPaidSubscriber` (`completed.pay` : quota priorité 20, décrément atomique 10, email de confirmation −10 avec `try/catch`) ; `OrderRefundedSubscriber` (`completed.refund` : remise en stock si la source est `paid`). Aucun abonné à `ship` ni `cancel`.
- **Passerelle** : `PaymentGatewayInterface::startPayment(Order): string` seulement ; `FakePaymentGateway` (alias). `OrderPaymentService::payer()` traduit les exceptions des abonnés en `PaymentOutcome` et réinitialise l'EntityManager (`ManagerRegistry::resetManager()`).
- **Annulations existantes** : « Simuler abandon » (`FakePaymentController::abandon`, par la cliente), rupture de stock au paiement (`OrderPaymentService`), action « Annuler » du back-office ; toutes passent par `OrderTransitioner` sans préciser de motif.
- **Back-office** (`OrderCrudController`) : actions `expedier`, `rembourser`, `annuler` en GET (confirmation) puis POST avec jeton CSRF à état `admin_commande_<transition>_<uuid>` ; appel direct de `OrderTransitioner` ; `ApercuRemboursement` annonce « remboursement simulé : aucun mouvement d'argent ».
- **Emails** : `EnvoyeurEmail` rend le corps **avant** l'envoi (aucune entité dans le message en file) ; `OrderConfirmationMailer` travaille dans la langue de la commande (`LocaleSwitcher::runWithLocale()`), lien absolu sur `DEFAULT_URI`. Transport des emails : `sync` en dev et en test, `async` ailleurs, avec `MESSENGER_TRANSPORT_DSN=doctrine://default` : **le message est inséré par la même connexion, donc dans la transaction d'`OrderTransitioner`** ; il disparaît avec elle en cas d'annulation.
- **Côté cliente** : `/compte/commandes` (liste) et `/compte/commandes/{id}` (détail : référence, statut, lignes du snapshot, lien de paiement si `ORDER_PAY`). `OrderVoter` : `ORDER_VIEW`, `ORDER_PAY`. `access_control` : `^/compte` en `ROLE_USER`, `^/commande` et `^/paiement` en `IS_AUTHENTICATED_FULLY`.
- **Démo** : `OrderFactory` pose les états avec `SANS_EFFETS` (client1 : `pending_payment`, `paid`, `shipped`, `cancelled`) ; en préproduction, quota de 3 exemplaires payés par 24 h (remboursés compris) et stock remis toutes les heures (`scripts/crontab.exemple`).
- **Point ouvert** (ADR 0006 § 7.3) : expiration des `pending_payment` « Plus tard » (`app:commandes:expirer` appliquant `cancel`).

## Décision

Les décisions ci-dessous ont été proposées puis **retenues par l'utilisatrice le 2026-12-13** ; les choix produit sont regroupés au § 13.

### 1. Adresse de livraison

| Option | Contenu | Coût | Risque |
|---|---|---|---|
| **A — Pas d'adresse** | L'expédition simulée porte un transporteur, un numéro et des dates, sans destination. | nul | aucun ; réalisme moindre |
| B — Adresse saisie à la validation, copiée dans la commande | Champs `nom`, `ligne1`, `ligne2?`, `codePostal`, `ville`, `pays` (liste fermée ISO 3166, par ex. BE, FR, LU, CH, GB, JP) en colonnes `shipping_*` de `customer_order`, posées à la création comme `locale`, sans setter ; DTO `readonly` validé, formulaire sur `/commande` ; affichage dans le détail, les emails et le back-office ; textes fr/en/ja. | un lot de plus (≈ 30 à 40 tests), une migration, formulaire de validation à deux étapes | **données personnelles réelles sur une démo publique** : page « données personnelles » (3 langues) à compléter, durée de conservation et purge à définir ; formats d'adresse par pays (Japon : ordre inverse, code postal `NNN-NNNN`) |
| C — Carnet d'adresses sur `User` + copie dans la commande | B, plus une entité `Address` gérée dans « Mon compte ». | deux lots | idem B, en plus durable |

**Recommandé : A.** La démo est publique et en `noindex` ; une adresse n'apporte rien au parcours simulé et ferait collecter des adresses réelles (minimisation du RGPD, ADR 0009). Si l'utilisatrice choisit B, elle s'ajoute en lot 0 (avant le lot 1) avec le même principe que le snapshot `OrderItem` : copie à la création, aucune modification ensuite, aucune clé étrangère.

### 2. Expédition simulée

**Données sur `Order`** (une migration, colonnes nullables, aucune modification des commandes existantes) :

| Propriété | Colonne | Type | Règle |
|---|---|---|---|
| `shippedAt` | `shipped_at` | `DATETIME_IMMUTABLE` nullable | posée une seule fois par `setMarking(Shipped)` |
| `carrier` | `carrier` | `VARCHAR(32)` `enumType: Transporteur` nullable | idem |
| `trackingNumber` | `tracking_number` | `VARCHAR(20)` nullable, index unique `UNIQ_CUSTOMER_ORDER_TRACKING` | idem (MariaDB admet plusieurs `NULL` sous un index unique) |

- **Transporteur fictif** : enum `App\Enum\Transporteur` (une seule valeur au départ, nom à choisir, § 13 question 3 ; proposition « Transports Pianissimo », transporteur spécialisé en pianos), traduisible (`TranslatableInterface`, clé `commande.transporteur.<valeur>` pour la mention « transporteur spécialisé »).
- **Numéro de suivi** : `PN-XXXX-XXXX-XXXX`, 12 caractères en base 32 de Crockford (sans I, L, O, U) issus de `random_bytes()` (60 bits), produit par un service `App\Expedition\GenerateurNumeroSuivi` (interface injectable, remplaçable en test). Collision : probabilité négligeable ; l'index unique la refuserait (transaction annulée, l'administratrice recommence) : pas de boucle de nouvel essai.
- **Pose des données sans setter**, sur le modèle de `paidAt` : un écouteur de `workflow.order_process.transition.ship` (avant l'écriture du marking) complète le contexte par `TransitionEvent::setContext()` avec `OrderContext::EXPEDITION` (objet `readonly` `DonneesExpedition` : transporteur, numéro), sauf si l'appelant l'a déjà fourni (fabriques de démo : numéros déterministes dérivés de la clé de démo) ; `Order::setMarking(Shipped, $context)` lit ce contexte et pose les trois propriétés si `shippedAt` est nul. Contexte absent à `ship` : `\LogicException` (erreur de programmation). Les données sont posées **même** avec `SANS_EFFETS` (ce ne sont pas des effets de bord : la commande de démo expédiée affiche son suivi) ; seuls les emails sont sautés. Point technique à vérifier par un test d'intégration : `Workflow::apply()` transmet au marking store le contexte modifié par l'événement `transition` (comportement de Symfony depuis 5.x).
- **Pas de page de suivi publique** chez un transporteur factice (`/suivi/{numero}`) : elle exposerait les commandes à l'énumération et ajouterait une surface sans intérêt. Le suivi s'affiche dans le détail de la commande de « Mon compte » (§ 5).
- **Livraison** :

| Option | Contenu | Coût |
|---|---|---|
| **A — Pas d'état `delivered` ; « livraison estimée le … »** calculée à l'affichage (`shippedAt` + délai constant du transporteur, par ex. 5 jours) | aucun changement du workflow ni de `OrderStatus` | faible |
| B — Nouvel état `delivered` et transition `deliver` (`shipped` → `delivered`), déclenchée en back-office ou par commande console | `OrderStatus::Delivered`, `workflow.yaml`, `refund` depuis `delivered` aussi, `ApercuRemboursement`, traductions `commande.statut.delivered` (3 langues), filtre du back-office, `OrderFactory`, `CLAUDE.md` § 4.3 à amender (liste des états), email de livraison, tests de graphe | moyen (≈ 25 tests de plus) |

**Recommandé : A.** B n'apporte qu'un email de plus et touche la liste des états fixée par `CLAUDE.md`.

- **Qui déclenche `ship`** : le back-office (action existante, inchangée côté contrôleur) ; en option (§ 13 question 6), une commande console de démo `app:demo:expedier-commandes --minutes=15` qui expédie les commandes `paid` depuis plus de N minutes (une par une, par `OrderTransitioner`), lancée par la crontab de préproduction pour que le parcours public aille jusqu'à l'expédition sans intervention.

### 3. Remboursement par la passerelle

**Contrat** (ajout à `PaymentGatewayInterface`) :

```php
/**
 * Rembourse intégralement une commande payée (montant : Order::getTotalInCents()).
 * Doit être idempotent par commande : un second appel pour la même commande ne rembourse pas deux fois
 * (clé d'idempotence « refund-<uuid> » côté Stripe).
 *
 * @throws RemboursementRefuseException si la passerelle refuse (message traduisible, sans détail technique)
 */
public function refund(Order $order): Remboursement;
```

- `App\Payment\Remboursement` : `final readonly class` (`reference` : `string`, `montantEnCentimes` : `int`). **Montant total seulement** : `refunded` est un état terminal ; un remboursement partiel exigerait des montants par ligne, un état intermédiaire et un total remboursé : écarté (§ Alternatives).
- `FakePaymentGateway::refund()` : renvoie `new Remboursement('SIMU-RB-'.<uuid de la commande>, $order->getTotalInCents())` ; toujours accepté, sans état (donc idempotent). Le refus est couvert en test par une passerelle de substitution (pas de bouton « simuler un refus » en back-office ; § 13 question 4).
- **Données sur `Order`** (même migration) : `refundedAt` (`refunded_at`, nullable) et `refundReference` (`refund_reference VARCHAR(64)`, nullable), posées une seule fois par `setMarking(Refunded, $context)` à partir de `OrderContext::REMBOURSEMENT`.
- **Ordre des opérations**, tout dans la transaction verrouillée d'`OrderTransitioner` :
  1. `refresh(PESSIMISTIC_WRITE)`, `can('refund')` (sinon `AlreadyProcessed`) ;
  2. écouteur `workflow.order_process.transition.refund` (`App\EventSubscriber\OrderRefundGatewaySubscriber`) : appel de `refund()` (sauf `SANS_EFFETS`), contrôle `montantEnCentimes === totalInCents` (sinon `\LogicException`), puis `setContext()` avec le `Remboursement` ;
  3. `setMarking(Refunded)` : `refundedAt`, `refundReference` ;
  4. `completed.refund` : remise en stock (`OrderRefundedSubscriber`, inchangé, priorité 0), puis email (priorité −10, § 4).
- **Échec de la passerelle** : `RemboursementRefuseException` → transaction annulée (aucune remise en stock, aucun email ; en préproduction le message Messenger est annulé avec elle) → `App\Service\OrderRefundService::rembourser(Order): RefundOutcome` (`Refunded`, `AlreadyProcessed`, `GatewayRefused`) réinitialise l'EntityManager comme `OrderPaymentService` ; le back-office affiche un flash d'erreur. `OrderCrudController::rembourser()` appelle ce service au lieu d'`OrderTransitioner` (seul changement du contrôleur).
- **Échec après la passerelle** (erreur SQL, validation de la transaction) : l'argent serait rendu mais la commande resterait `paid` ou `shipped`. Journal `critical` avec la référence ; un nouvel essai de l'administratrice est sans danger grâce à l'idempotence exigée par le contrat. Avec la passerelle simulée, sans conséquence.
- **Verrou tenu pendant l'appel externe** : acceptable (action rare, réservée aux administratrices) ; la future implémentation Stripe fixera un délai d'attente HTTP court (10 s). Si Stripe rend les remboursements asynchrones (statut `pending` puis webhook), l'état `refunded` signifiera « remboursement émis » ; un échec tardif serait journalisé et traité à la main (hors périmètre).
- **Pas de référence de paiement** sur `Order` à cette étape : la passerelle simulée n'en a pas besoin ; Stripe ajoutera sa colonne (`payment_intent_id`) avec sa propre migration, sans changer la signature de `refund()`.
- `ApercuRemboursement` : « Le remboursement est demandé à la passerelle (simulée : aucun mouvement d'argent). Un email est envoyé à la cliente. » ; la phrase sur la remise en stock reste.

### 4. Emails à la cliente

- **Motif d'annulation** : enum `App\Enum\MotifAnnulation` (`cliente`, `administration`, `rupture_de_stock`, `expiration`), passé par `OrderContext::MOTIF_ANNULATION` ; `OrderTransitioner::appliquer(Order, string $transition, array $context = [])` gagne un paramètre de contexte (fusionné, jamais `SANS_EFFETS` depuis un contrôleur). `setMarking(Cancelled)` pose `cancelledAt` (`cancelled_at`) et `cancellationReason` (`cancellation_reason VARCHAR(32)`, nullable) ; motif absent : `\LogicException`. Appelants : `FakePaymentController::abandon` (`cliente`), `OrderPaymentService` (`rupture_de_stock`), back-office (`administration`), commande d'expiration (`expiration`), annulation depuis « Mon compte » (`cliente`), fabriques (motif explicite).
- **Quels emails** :

| Événement | Email | Contenu |
|---|---|---|
| `completed.ship` | oui | lignes du snapshot, total, transporteur, numéro de suivi, livraison estimée, lien vers la commande |
| `completed.refund` | oui | montant remboursé (`Remboursement::montantEnCentimes`, filtre `prix`), mention « simulé : aucun mouvement d'argent » tant que la passerelle est factice, lien |
| `completed.cancel` motif `administration`, `rupture_de_stock`, `expiration` | oui | motif en clair, « aucun montant n'a été débité », lien |
| `completed.cancel` motif `cliente` | **non (recommandé)** | la cliente vient d'agir et voit la confirmation à l'écran |

- **Mise en œuvre** : un service `App\Service\OrderStatusMailer` (méthodes `expedition()`, `remboursement()`, `annulation()`) bâti comme `OrderConfirmationMailer` (langue de la commande par `LocaleSwitcher::runWithLocale()`, `TemplatedEmail::locale()`, lien absolu sur `DEFAULT_URI`, rendu par `EnvoyeurEmail`), plus un abonné `App\EventSubscriber\OrderStatusEmailSubscriber` (trois écouteurs `completed.*`, priorité −10, `SANS_EFFETS` ignoré, `try/catch` avec journal `error` sans l'email de la cliente : le changement d'état est acquis). Le code commun des deux mailers (en-têtes, URL, langue) est extrait dans une classe partagée plutôt que dupliqué.
- **Gabarits** : `templates/emails/commande_expediee`, `commande_remboursee`, `commande_annulee` (`.html.twig` et `.txt.twig`), sur le modèle de `commande_confirmation` (lignes du snapshot uniquement, styles en ligne autorisés dans les emails : hors CSP du site). Clés `commande_expediee.*`, `commande_remboursee.*`, `commande_annulee.*` (dont `motif.<valeur>`) dans `emails+intl-icu.{fr,en,ja}.yaml` ; anglais britannique, japonais non relu par un locuteur natif.
- **Synchrone / asynchrone** : inchangé (sync en dev et test, Mailpit ; async en préproduction par le worker). Avec le transport Doctrine sur la connexion par défaut, l'email en file **suit la transaction** : jamais envoyé pour une transition annulée. En dev (sync), un email part avant la validation : risque déjà accepté pour le paiement (ADR 0006 § 5).
- **Doublons** : le verrou pessimiste d'`OrderTransitioner` garantit qu'un événement `completed.*` n'est émis qu'une fois par commande et par transition, et les trois états cibles sont terminaux ou à sens unique ; aucune table d'envois n'est nécessaire. Le worker Messenger peut, en cas d'échec SMTP puis de nouvel essai, renvoyer un email déjà accepté par le serveur : risque inhérent au transport, accepté.
- **Email de confirmation de paiement** : inchangé.

### 5. Côté cliente (« Mon compte »)

- **Détail de la commande** : liste chronologique (« Commande passée le … », « Payée le … », « Expédiée le … par {transporteur}, numéro de suivi {numéro}, livraison estimée le … », « Remboursée le … », « Annulée le … : {motif} ») à partir des dates posées par le workflow ; dates par `format_date` (`twig/intl-extra`, fuseau `Europe/Brussels`, comme aujourd'hui) ; commandes antérieures à la migration (dates nulles) : ligne omise. Liste des commandes : statut inchangé, numéro de suivi en plus si expédiée (facultatif).
- **Annulation par la cliente** (§ 13 question 7) :
  - `pending_payment` → **oui (recommandé)** : bouton « Annuler cette commande » sur le détail, formulaire POST vers `/commande/{id}/annuler` (sous `^/commande`, donc `IS_AUTHENTICATED_FULLY`, routes localisées), jeton CSRF à état `commande_annuler_<uuid>`, attribut de voteur `ORDER_CANCEL` (propriétaire et `pending_payment`, refus en 404 comme `ORDER_VIEW`), contrôleur maigre (`OrderTransitioner` avec motif `cliente`), redirection 303 et flash. Indépendant de la passerelle (contrairement à « Simuler abandon », actif seulement si `PAYMENT_GATEWAY=fake`). Pas de page de confirmation : rien n'a été débité et la cliente peut recommander.
  - `paid` non expédiée → **non (recommandé)** : ce serait un remboursement déclenché par la cliente (argent, remise en stock, contournement possible du quota par cycles commande-remboursement, bien que le quota compte les remboursées). Elle contacte la boutique ; l'administratrice rembourse.

### 6. Expiration des commandes `pending_payment`

**Recommandé : l'inclure** (petit coût, l'infrastructure de motif et d'email existe désormais) :

- `app:commandes:expirer [--heures=N]` (défaut : paramètre `app.commandes.expiration_heures`, variable `COMMANDES_EXPIRATION_HEURES`, **24** proposé ; § 13 question 8) : sélectionne les identifiants des commandes `pending_payment` dont `created_at < maintenant − N h` (horloge `ClockInterface`, testable par `MockClock`), puis applique `cancel` (motif `expiration`) une par une par `OrderTransitioner` (verrou ; une commande payée entre-temps est ignorée) ; `clear()` de l'EntityManager par paquets ; sortie : nombre de commandes expirées.
- Index : l'index existant `IDX_CUSTOMER_ORDER_STATUS` suffit au volume d'une démo ; un index composite (`status`, `created_at`) n'est pas ajouté.
- Préproduction : ligne dans `scripts/crontab.exemple` (toutes les heures, à la 10ᵉ minute) et dans `docs/devops/vps-preprod.md`.
- Sans réservation de stock (ADR 0006 option A), l'expiration ne libère rien : elle nettoie l'historique et prévient la cliente.

### 7. Back-office

- Actions et confirmations inchangées (GET puis POST, jeton à état). Textes de confirmation complétés : « Un numéro de suivi sera attribué et un email envoyé à la cliente » (expédier), aperçu du remboursement (§ 3), « Un email est envoyé à la cliente » (annuler).
- `OrderCrudController::rembourser()` passe par `OrderRefundService` (flash d'erreur si `GatewayRefused`) ; `annuler()` transmet le motif `administration`.
- Détail : champs en lecture seule « Transporteur », « Numéro de suivi », « Expédiée le », « Remboursée le », « Référence du remboursement », « Annulée le », « Motif d'annulation » (`onlyOnDetail`, libellés français, back-office en français seulement).
- Filtres, droits (`ROLE_ADMIN` + `IS_AUTHENTICATED_FULLY`), absence de formulaire d'édition : inchangés.

### 8. Schéma, workflow, événements

- **Une migration** (agent `migrations`), table `customer_order` seulement : `shipped_at`, `carrier`, `tracking_number` (+ index unique), `refunded_at`, `refund_reference`, `cancelled_at`, `cancellation_reason`, toutes nullables, sans remplissage des commandes existantes ; `down()` les retire. `doctrine:schema:validate` propre.
- **Workflow** : graphe **inchangé** (option A du § 2) ; contexte enrichi (`OrderContext::EXPEDITION`, `REMBOURSEMENT`, `MOTIF_ANNULATION`).
- **Événements** : `transition.ship` (données d'expédition), `transition.refund` (passerelle), `completed.ship` / `completed.refund` / `completed.cancel` (emails), `completed.refund` (remise en stock, inchangée), `completed.pay` (inchangé).
- `docs/architecture/database-schema.md`, `overview.md`, `vps-preprod.md` à mettre à jour (`redacteur-docs`) ; à l'acceptation, une note dans l'ADR 0006 (§ 7.3, expiration) et l'ADR 0007 (§ 5 et § 11.2, emails et `refund()`) renvoie vers la présente ADR.

### 9. Invariants préservés

- Montants en **centimes entiers** (`Remboursement::montantEnCentimes` `int`, comparaison stricte au total) ; aucun `float`.
- **Aucun `setStatus()`** : toutes les données nouvelles sont posées par `setMarking()` (méthode `@internal` du marking store) à partir du contexte du workflow, une seule fois ; aucune méthode publique d'écriture ajoutée à `Order`. Pas de `readonly` sur les nouvelles propriétés (dates et enum : objets ; ADR 0005).
- Transitions par **`OrderTransitioner`** uniquement (back-office, « Mon compte », commandes console).
- **UUIDv7** inchangés ; aucune entité nouvelle.
- **Snapshot `OrderItem`** : seule source des lignes dans les emails et le détail.
- **`PaymentGatewayInterface`** : le back-office ne connaît que `OrderRefundService` ; une passerelle Stripe n'aura qu'à implémenter `refund()`.
- **CSP** : aucun script ni style en ligne ajouté au site (le bouton d'annulation est un formulaire HTML).
- Textes en fr, en (britannique), ja (non relu) ; `TraductionsCompletesTest`, `AucunTexteEnDurTest` et `debug:translation --only-missing` restent verts ; back-office en français.

### 10. Sécurité et préproduction

- **Surfaces nouvelles** : une action POST publique authentifiée (annulation par la cliente) et un appel sortant vers la passerelle (simulé). **`auditeur-securite` recommandé, en passage court** après le lot 3 (voteur, CSRF à état, 404 pour la commande d'une autre, `IS_AUTHENTICATED_FULLY`, absence d'email dans les journaux, numéro de suivi non devinable mais non secret).
- **Limites de démo** (ADR 0009) : inchangées. Le quota compte toujours les commandes remboursées ; l'annulation d'une `pending_payment` n'y touche pas (jamais payée). Aucun limiteur sur l'annulation (opération bornée par le nombre de commandes, elles-mêmes limitées à 10 par heure).
- **SMTP** : jusqu'à deux emails de plus par commande en préproduction (expédition, puis éventuellement remboursement ou expiration) ; volume compatible avec les limites de commande.
- **Expédition automatique de démo** (si retenue) : n'écrit que des commandes `paid`, sans effet sur le stock ni le quota.

### 11. Découpage en lots

Chacun : `dev-symfony` → (`migrations`) → `testeur` → `verificateur`.

1. **Données d'expédition, motifs et remboursement par la passerelle** : enums `Transporteur` et `MotifAnnulation`, `OrderContext`, paramètre de contexte d'`OrderTransitioner`, `setMarking()`, `GenerateurNumeroSuivi`, écouteurs `transition.ship` et `transition.refund`, `PaymentGatewayInterface::refund()`, `Remboursement`, `RemboursementRefuseException`, `FakePaymentGateway::refund()`, `OrderRefundService` et `RefundOutcome`, motifs passés par tous les appelants de `cancel`, `OrderFactory` (motif, données d'expédition déterministes), back-office (service de remboursement, champs du détail, textes de confirmation) → `migrations` (une migration) → `testeur` → `verificateur`.
2. **Emails à la cliente** : `OrderStatusMailer` (code commun extrait d'`OrderConfirmationMailer`), `OrderStatusEmailSubscriber`, six gabarits, clés `emails` en fr/en/ja → `testeur` → `verificateur` ; contrôle dans Mailpit par l'utilisatrice.
3. **« Mon compte »** : chronologie du détail, livraison estimée, annulation par la cliente (route, voteur, CSRF, flash), textes `messages` fr/en/ja → `testeur` → `auditeur-securite` (court) → `dev-symfony` si besoin → `verificateur`.
4. **Commandes console et documentation** : `app:commandes:expirer`, `app:demo:expedier-commandes` (si retenue), `scripts/crontab.exemple` → `testeur` → `verificateur` → `redacteur-docs` (schéma, vue d'ensemble, `vps-preprod.md`, README si besoin).

Si l'adresse de livraison (§ 1, option B) est retenue : lot 0 préalable (`dev-symfony` → `migrations` → `testeur` → `auditeur-securite` → `verificateur`), avec mise à jour de la page « données personnelles » dans les trois langues.

### 12. Tests

- **Unitaires** : `GenerateurNumeroSuivi` (format, alphabet de Crockford, deux appels différents) ; `Order::setMarking()` (données d'expédition, de remboursement et d'annulation posées une seule fois, `\LogicException` sans contexte, rien de posé pour les autres états) ; `FakePaymentGateway::refund()` (montant = total, référence stable) ; `MotifAnnulation` et `Transporteur` traduisibles ; calcul de la livraison estimée.
- **Intégration** : `OrderTransitioner` avec contexte ; `ship` pose transporteur, numéro et date (et le contexte modifié par `transition.ship` atteint bien `setMarking()`) ; unicité du numéro en base ; `OrderRefundService` : succès (stock remis si `paid`, pas si `shipped`, référence enregistrée), refus de la passerelle de substitution (rien de modifié, EntityManager utilisable ensuite, aucun email), commande déjà remboursée (`AlreadyProcessed`, passerelle non appelée), montant incohérent (`\LogicException`) ; `SANS_EFFETS` : passerelle non appelée, aucun email, données d'expédition posées ; migration (`migrate` puis `schema:validate`) ; `app:commandes:expirer` avec `MockClock` (seuil, commande payée ignorée, motif `expiration`, email envoyé) ; `app:demo:expedier-commandes` (si retenue).
- **Emails** (`assertEmailCount`, `getMailerMessage`) : un email par `ship`, `refund`, `cancel` (motifs administration, rupture de stock, expiration), aucun pour le motif `cliente` ni pour `SANS_EFFETS` ; sujet et corps dans la langue de la commande (fr, en, ja) ; lien absolu localisé ; numéro de suivi et lignes du snapshot présents ; échec d'envoi journalisé sans annuler la transition ; aucune entité dans le message sérialisé (test existant à étendre).
- **Fonctionnels** : back-office (expédier → numéro affiché au détail ; rembourser → flash, référence ; refus simulé → flash d'erreur, état inchangé ; textes de confirmation) ; « Mon compte » en fr/en/ja (chronologie, transporteur, numéro, livraison estimée, motif d'annulation, commande antérieure sans dates) ; annulation par la cliente : succès, jeton faux ou absent, commande d'une autre (404), commande payée (bouton absent, POST refusé), connexion par cookie seulement (reconnexion exigée), double envoi (`deja_traitee`) ; « Simuler abandon » passe le motif `cliente` (aucun email).
- **Architecture** : aucun appel à `OrderTransitioner::appliquer(..., CANCEL)` sans motif (test de recherche dans `src/`, ou contrôle à l'exécution suffisant par la `\LogicException`) ; règle `RegleLangueTest` inchangée (la route d'annulation est sous `^/commande`).
- **Durée de la suite** (≈ 991 tests, ~7 min 30 en trois blocs) : environ **80 à 110 tests** de plus (≈ +9 %), surtout fonctionnels et d'emails ; estimation **≈ 8 min 10 à 8 min 30**, toujours en trois blocs (le bloc `Integration`/`Unit`/`Architecture` grossit le plus). Au-delà de 9 min pour un bloc, regrouper les tests d'emails par fournisseur de données. À mesurer par `verificateur`.

### Risques

- **Contexte de `transition` non propagé** au marking store (changement de comportement du composant) : couvert par le test d'intégration du § 12 ; repli : générer le numéro dans un service appelé avant `appliquer()` et le passer dans le contexte.
- **Remboursement effectué mais transaction annulée** (futur Stripe) : idempotence exigée par le contrat, journal `critical` ; sans objet avec la passerelle simulée.
- **Email envoyé pour une transition annulée** en dev (transport sync) : déjà accepté (ADR 0006) ; impossible en préproduction (transport Doctrine transactionnel).
- **Oubli du motif** dans un nouvel appelant de `cancel` : `\LogicException` immédiate, couverte par les tests.
- **Commandes déjà expédiées ou remboursées avant la migration** : dates et numéro nuls, affichage adapté.
- **Traductions** : japonais non relu ; anglais à relire par l'utilisatrice (« dispatched » plutôt que « shipped » en anglais britannique pour le libellé d'email, le statut `shipped` restant traduit comme aujourd'hui).
- **Durée de la suite** : voir § 12.

## Conséquences

- La cliente est informée de chaque étape après le paiement (expédition, remboursement, annulation non demandée par elle), dans la langue de sa commande, et voit le suivi dans « Mon compte ».
- `PaymentGatewayInterface` gagne `refund()` ; le remboursement passe par un service qui traduit les refus en résultat, comme le paiement ; Stripe n'aura qu'à l'implémenter (avec une colonne de référence de paiement).
- `customer_order` gagne sept colonnes nullables ; le graphe `order_process` et `OrderStatus` ne changent pas.
- Le point ouvert « expiration des `pending_payment` » est fermé (si retenu) ; la crontab de préproduction gagne une ou deux tâches.
- ADR 0007 § 11.2 (« pas d'email à la cliente à cette étape ») est levée par la présente ADR.

## Alternatives écartées

- **Adresse de livraison obligatoire** et **carnet d'adresses** : voir § 1 (données personnelles réelles sur une démo publique, coût).
- **État `delivered`** : voir § 2 (touche `CLAUDE.md` § 4.3, faible bénéfice).
- **Page de suivi publique du transporteur fictif** : énumération des numéros, surface inutile.
- **Saisie du numéro de suivi par l'administratrice** : rien à saisir dans une simulation ; ajoutable plus tard par un formulaire sur la page de confirmation si un vrai transporteur est branché.
- **Numéro dérivé de l'UUID de la commande** (HMAC avec `APP_SECRET`) : élégant et déterministe, mais lie les numéros au secret ; un tirage aléatoire avec index unique est plus simple.
- **Setters publics sur `Order`** (`marquerExpediee()`, `enregistrerRemboursement()`) : appelables hors workflow ; le contexte lu par `setMarking()` garde un seul point d'écriture, comme `paidAt`.
- **Journal générique des transitions** (table `order_event`) : plus général (historique complet, auteur de chaque action), mais une entité, une migration et un affichage de plus pour trois dates ; à reconsidérer si un historique d'audit du back-office devient nécessaire.
- **Remboursement partiel** : montants par ligne, état intermédiaire, total remboursé ; hors besoin.
- **État intermédiaire `refund_pending`** (appel à la passerelle hors transaction, puis confirmation) : nécessaire seulement pour des remboursements asynchrones longs ; à réévaluer avec Stripe.
- **Appel à la passerelle dans le contrôleur** : contraire aux contrôleurs maigres et à l'atomicité avec la remise en stock.
- **Table des emails envoyés** contre les doublons : le verrou d'`OrderTransitioner` et les états terminaux suffisent.
- **Annulation d'une commande payée par la cliente** : voir § 5.

## 13. Décisions à faire valider par l'utilisatrice

**Acceptée le 2026-12-13 :** l'utilisatrice retient toutes les recommandations (1 à 11), dont l'absence d'adresse de livraison (option A), l'absence d'état « livrée » (livraison estimée à la date d'expédition + 5 jours), le transporteur fictif « Transports Pianissimo » et ses numéros `PN-XXXX-XXXX-XXXX`, le remboursement total par `PaymentGatewayInterface::refund()`, aucun email quand la cliente annule elle-même, l'expédition automatique de démo (`app:demo:expedier-commandes`), l'annulation par la cliente limitée aux commandes en attente de paiement, l'expiration des commandes en attente de paiement **au bout de 24 heures** (`app:commandes:expirer`, `COMMANDES_EXPIRATION_HEURES=24`), la chronologie sans numéro de suivi dans la liste des commandes, l'audit de sécurité court après le lot 3 et les quatre lots de l'étape 16 de `PLAN.md`.

1. **Adresse de livraison** : aucune dans cette sandbox (option A), plutôt qu'une adresse saisie à la validation et copiée dans la commande (B) ou un carnet d'adresses (C) ? — *Recommandé : A (démo publique, pas de collecte d'adresses réelles) ; B reste possible en lot 0.*
2. **Pas d'état « livrée »** : livraison estimée affichée (date d'expédition + 5 jours), sans nouvel état dans le workflow ? — *Recommandé : oui (option A du § 2) ; délai à ajuster librement.*
3. **Transporteur fictif** : un seul, nommé « Transports Pianissimo » (spécialiste du transport de pianos), numéro de suivi `PN-XXXX-XXXX-XXXX` aléatoire ? — *Recommandé : oui ; nom et préfixe à changer librement.*
4. **Remboursement** : total seulement, par `PaymentGatewayInterface::refund()`, passerelle simulée toujours acceptante (refus testé seulement par une passerelle de substitution, sans bouton « simuler un refus » en back-office) ? — *Recommandé : oui.*
5. **Emails à la cliente** : expédition, remboursement, annulation par l'administration, par rupture de stock et par expiration ; **pas d'email** quand la cliente annule elle-même ? — *Recommandé : oui.*
6. **Expédition automatique de démo** : commande `app:demo:expedier-commandes` qui expédie les commandes payées depuis plus de 15 minutes, lancée par la crontab de préproduction (toutes les 15 minutes), pour que les visiteuses voient le parcours complet ? — *Recommandé : oui (sinon l'expédition n'a lieu que par le back-office).*
7. **Annulation par la cliente** depuis « Mon compte » : permise pour une commande en attente de paiement (bouton direct, sans page de confirmation), **refusée** pour une commande payée non expédiée ? — *Recommandé : oui.*
8. **Expiration des commandes en attente de paiement** incluse dans cette étape (`app:commandes:expirer`, **24 heures**, toutes les heures en préproduction, email « commande expirée ») ? — *Recommandé : oui ; délai à choisir (24 h ou 48 h).*
9. **Chronologie dans le détail d'une commande** (passée, payée, expédiée avec suivi, remboursée, annulée avec motif) et numéro de suivi dans la liste des commandes ? — *Recommandé : chronologie oui ; numéro dans la liste facultatif (recommandé : non, pour garder la liste compacte).*
10. **Audit de sécurité court** après le lot 3 (annulation par la cliente) ? — *Recommandé : oui.*
11. **Découpage en quatre lots** (données et remboursement ; emails ; « Mon compte » ; commandes console et documentation), étape 16 de `PLAN.md` ? — *Recommandé : oui.*

## Amendements

### 2026-12-13 — écarts et décisions pendant les lots 2 et 3

Réalisé différemment ou décidé après l'acceptation (commits `7dbf517`, `92c8d90`, `caf7aed`).

1. **Double clic sur « Annuler cette commande »** (§ 5) : une commande déjà annulée par la cliente ne renvoie pas une 404 mais le message neutre `deja_traitee` et une redirection 303, comme « Simuler abandon ». Les autres refus d'`ORDER_CANCEL` (commande d'une autre, commande payée) restent en 404.
2. **Bouton d'annulation en connexion complète seulement** (§ 5, audit B3) : une cliente reconnue par le cookie « se souvenir de moi » voit à la place un lien « Reconnectez-vous » vers `/connexion?_target_path=<chemin>`. Seul un chemin local est accepté (`//hote`, `/\` et URL absolues refusés), pour éviter toute redirection ouverte.
3. **Jeton CSRF absent ou vide** traité comme un jeton faux (flash + 303, aucune action) pour l'annulation par la cliente, la validation du panier et le paiement simulé (`NotBlank` retiré des trois DTO). Auparavant : 422 ou 400. Même règle que le back-office (ADR 0007).
4. **Dates** (§ 5 : « dates par `format_date` ») : remplacées par les filtres Twig `date_site` et `date_heure_site` (fuseau `Europe/Brussels`), qui formatent selon `Langue::localeDeFormatage()` (`en` → `en_GB`, sinon la langue elle-même). L'anglais britannique s'applique donc aussi aux dates (« 19 December 2026 »), sur le site comme dans les emails ; `format_date` et `format_datetime` ne sont plus utilisés directement.
5. **Audit court après le lot 3** (§ 10) : aucune faille critique ni haute.
   - **M1** (exceptions complètes dans les journaux, adresse email possible dans un message SMTP) : corrigé, seule la classe de l'exception est journalisée ; test d'architecture `RegleJournauxTest`.
   - **M2** : corrigé par le processeur `App\Log\MasqueDonneesPersonnellesProcessor` (tous canaux : exceptions réduites à leur classe, clés sensibles et adresses email masquées) ; en production, canal `security` sorti du tampon `fingers_crossed` vers un gestionnaire dédié à partir de `warning`.
   - **B1** (emails en échec conservés sans limite dans `messenger_messages`) : purge à 30 jours ajoutée au lot 4 et mentionnée dans la page « Données personnelles ».
   - **B2** (échec de mise en file avalé : transition validée sans email) : **accepté**, conforme au § 4 (échec journalisé sans annuler la transition).
   - **B4** (collision de numéro de suivi sur 60 bits : l'expédition échoue proprement sur l'index unique) : **accepté**.
6. **Annulation pour rupture de stock au paiement** : envoie désormais l'email d'annulation (motif `rupture_de_stock`, § 4) ; c'est un changement de comportement par rapport à l'étape 10, où cette annulation était silencieuse. Les tests de rupture de stock attendent cet email.
