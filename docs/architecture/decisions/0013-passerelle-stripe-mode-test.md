# 0013 — Passerelle Stripe en mode test

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-14
- **Statut :** acceptée le 2026-12-14 (toutes les recommandations du § 14 retenues par l'utilisatrice ; réponses au § 15) ; les trois choix produit (compte Stripe, Stripe sur la démo publique, pages légales) restent ouverts ; amendée le 2026-12-14 (lots 1 à 4, voir « Amendements »)
- **Auteur :** agent `architecte`
- **Liens :** `CLAUDE.md` § 4.4 ; ADR 0002 (marking store, `setMarking()`), 0005 (`readonly`), 0006 (workflow `order_process`, verrou pessimiste, pas de réservation de stock), 0008 (CSP par nonce), 0009 (préproduction : secrets, emails asynchrones, quotas, `compose.prod.yaml`), 0010 (langues fr/en/ja, `customer_order.locale`), 0012 (contrat `refund()`, `OrderRefundService`, motifs d'annulation, expiration à 24 h, règles des journaux) ; `PLAN.md`, « Plus tard » ; `.claude/MEMORY.md`, points ouverts « Paiement, reportés » (B4, email dans la transaction du `pay`)

## Contexte

`CLAUDE.md` § 4.4 : isoler le paiement derrière `PaymentGatewayInterface` « pour permettre de basculer facilement vers Stripe Test Mode (via le composant `Webhook` de Symfony) sans toucher aux contrôleurs ».

État constaté le 2026-12-14 (branche `feature/17/stripe`, depuis `main` `c7bf683`) :

- **Contrat** (`src/Payment/PaymentGatewayInterface.php`) : `startPayment(Order): string` (URL de redirection ; le docblock exige déjà une liste blanche d'hôtes pour une passerelle externe, point B4) et `refund(Order): Remboursement` (total, idempotent par commande, clé « refund-<uuid> » annoncée, `RemboursementRefuseException`). Implémentation unique `FakePaymentGateway` (`#[AsAlias]`).
- **Appels de `startPayment()`** : `CheckoutController::valider()` (POST, après création de la commande) et **`AccountOrderController::detail()` (GET, à chaque affichage du détail d'une commande payable)**. Sans effet avec la passerelle simulée ; avec Stripe, chaque affichage créerait une session de paiement (appel réseau et effet de bord sur un GET).
- **Paiement simulé** : `FakePaymentController` (`/paiement/{id}`, routes conditionnées par `service('passerelle_simulee').estActive()`, `PAYMENT_GATEWAY=fake`) ; « Simuler succès » → `OrderPaymentService::payer()` → `OrderTransitioner::appliquer(PAY)` (transaction, `refresh(PESSIMISTIC_WRITE)`, `can()`, `apply()`).
- **`completed.pay`** (`OrderPaidSubscriber`) : quota de démo (priorité 20), décrément atomique du stock (10), email de confirmation (−10, échec journalisé). Quota dépassé → transaction annulée, commande toujours payable ; stock insuffisant → transaction annulée puis `cancel` (motif `rupture_de_stock`, email).
- **Remboursement** : `OrderRefundService` → `refund` → `OrderRefundGatewaySubscriber` (`transition.refund`, sous le verrou) → `PaymentGatewayInterface::refund()` ; contrôle du montant ; `setMarking(Refunded)` pose `refundedAt` et `refundReference` depuis le contexte. ADR 0012 § 3 : « Stripe ajoutera sa colonne (`payment_intent_id`) avec sa propre migration » ; délai HTTP court (10 s) car le verrou est tenu pendant l'appel.
- **Annulation et expiration** : `cancel` depuis `pending_payment` seulement, motif obligatoire ; `app:commandes:expirer` (24 h).
- **Limites de démo** (`LimitesDeDemoSubscriber`) : `commande_validation` (10/h/compte) et `paiement_simule` (20/h/compte, routes `app_paiement_*`).
- **CSP** (`nelmio_security.yaml`) : `default-src 'none'`, `form-action 'self'`, `connect-src 'self'`, pas de `frame-src`.
- **Préproduction** : `compose.prod.yaml` **fixe** `PAYMENT_GATEWAY: fake` ; secrets dans `secrets.env` ; entrypoint qui refuse les valeurs de dev ; emails par Messenger (transport Doctrine, dans la transaction) ; montants de démo jusqu'à 180 000 € (18 000 000 centimes).
- **Dépendances** : `symfony/http-client` 7.4 présent ; ni `symfony/webhook`, ni `symfony/remote-event`, ni `stripe/stripe-php`.

## Décision

Propositions ci-dessous ; les choix sont regroupés au § 14.

### 1. Intégration : Stripe Checkout (page hébergée)

| Option | Contenu | CSP | PCI | Langues | Cohérence avec `startPayment()` |
|---|---|---|---|---|---|
| **A — Checkout hébergé** | Création d'une Checkout Session côté serveur, redirection 303 vers `checkout.stripe.com`, retour sur `success_url` / `cancel_url` | `form-action` élargi à `https://checkout.stripe.com` (redirection après POST) ; rien d'autre | SAQ A : aucune donnée de carte chez nous | `locale` de la session : `fr`, `en-GB`, `ja` (depuis `Order::getLocale()`) | parfaite : renvoie une URL |
| B — Payment Element (Payment Intents) | Formulaire intégré par Stripe.js dans une page du site | `script-src https://js.stripe.com`, `frame-src https://js.stripe.com https://hooks.stripe.com`, `connect-src https://api.stripe.com`, plus d'éventuels domaines 3-D Secure ; script tiers sur nos pages | SAQ A également (iframes), mais script tiers chargé sur le site | `locale` de Stripe.js | non : il faut une page à nous, un contrôleur Stimulus et une clé publique |

**Recommandé : A.** Aucun script tiers sur le site (ADR 0008 inchangée hors `form-action`), aucune clé publique, aucun JavaScript ; le contrat `startPayment(): string` reste tel quel. Le prix : la cliente quitte le site le temps du paiement (habituel en mode test).

Paramètres de la session :

- `mode=payment`, `currency=eur`, `line_items[]` construits **depuis le snapshot `OrderItem`** (`price_data.unit_amount` = `unitPriceInCents`, `product_data.name` = `productName` dans la langue de la commande, `quantity`), sans image ni description ; contrôle avant envoi : somme des lignes === `Order::getTotalInCents()` (sinon `\LogicException`) ; total > 99 999 999 centimes (plafond Stripe en EUR) → `PaiementIndisponibleException` (§ 6).
- `client_reference_id` et `metadata[commande]` = UUID RFC 4122 de la commande, **seule métadonnée** ; `payment_intent_data.metadata[commande]` idem.
- `payment_intent_data.capture_method=manual` (§ 3), `payment_method_types` laissé à Stripe (cartes en mode test).
- `locale` selon la langue de la commande ; `customer_email` **non transmis** (§ 14 question 9) : Stripe le demande lui-même.
- `expires_at` = maintenant + 1 h (minimum Stripe : 30 min) ; une session par clic sur « Payer » (§ 2), sans stockage.
- `success_url` et `cancel_url` absolues, construites sur `DEFAULT_URI` (jamais l'hôte de la requête : `trusted_hosts` et worker sans requête), routes localisées de la langue de la commande ; `success_url` porte `{CHECKOUT_SESSION_ID}`.

### 2. Démarrage du paiement : bouton « Payer » en POST

Le détail d'une commande ne doit plus appeler `startPayment()` en GET. **Changement unique et indépendant de la passerelle** :

- nouvelle route `app_commande_payer` : `POST /commande/{id}/payer` (sous `^/commande`, donc `IS_AUTHENTICATED_FULLY` ; routes localisées), `ORDER_PAY` (refus en 404), jeton CSRF à état `commande_payer_<uuid>` (absent ou vide = faux, amendement 3 de l'ADR 0012), contrôle préalable du quota de démo (`QuotaDemoService::verifierPaiement()`, sans verrou : message immédiat au lieu d'un refus après le paiement), puis redirection 303 vers `startPayment()` ;
- `AccountOrderController::detail()` affiche un formulaire POST vers cette route au lieu du lien `paymentUrl` ;
- limiteur `paiement_demarrage` (20/h/compte) dans `LimitesDeDemoSubscriber` ;
- avec la passerelle simulée, cette route redirige vers `/paiement/{id}` comme aujourd'hui.

Ensuite, aucun contrôleur ne dépend de la passerelle : c'est le dernier changement de contrôleur exigé par une bascule (esprit de `CLAUDE.md` § 4.4). `CheckoutController::valider()` garde son appel (POST).

### 3. Autorisation puis capture : pas d'argent pris si le stock manque

Sans réservation de stock (ADR 0006), le stock et le quota ne sont vérifiés qu'au `pay`. Avec un débit immédiat, une rupture de stock ou une commande annulée entre-temps imposerait un remboursement compensatoire hors workflow (`cancel` part de `pending_payment`, `refund` exige `paid`).

| Option | Déroulement | Commande annulée / rupture / quota / deuxième session payée |
|---|---|---|
| **A — Capture manuelle** | Checkout **autorise** la carte (`requires_capture`) ; le webhook applique `pay` ; dans la même transaction, après le quota et le stock, la passerelle **capture** ; échec de capture = transaction annulée | l'autorisation est **libérée** (`cancel` du PaymentIntent) : aucun débit, aucun remboursement |
| B — Capture automatique + remboursement compensatoire | Débit à la validation chez Stripe ; `pay` au webhook | remboursement Stripe hors workflow, commande `cancelled` ayant été débitée puis remboursée ; un état ou un journal de plus pour suivre ces remboursements |

**Recommandé : A.** Il garde l'invariant de l'étape 10 (« produit retiré ou stock épuisé : non payable ») sans nouvelle transition ni nouvel état. Les autorisations non capturées expirent seules chez Stripe (7 jours pour les cartes) ; la libération explicite les rend aussitôt. Limite : la capture manuelle ne vaut que pour les cartes et quelques portefeuilles, suffisant en mode test.

**Point technique à vérifier au lot 2** (comme le contexte de `transition` dans l'ADR 0012) : la valeur de `payment_status` d'une Checkout Session à capture manuelle au moment de `checkout.session.completed`. La décision ne s'y fie pas : le traitement relit le PaymentIntent par l'API et exige `status = requires_capture` (ou `succeeded` si la capture a déjà eu lieu, § 4). *Traité au lot 2 : `payment_status` n'est pas utilisé (amendement du 2026-12-14, point 5).*

### 4. Webhooks : composant `symfony/webhook` + `symfony/remote-event`

**Chaîne :**

1. `POST /webhook/stripe` : `WebhookController` de Symfony (import `@FrameworkBundle/Resources/config/routing/webhook.php`, préfixe `/webhook`, **hors préfixe de langue** comme `/csp-rapport`), `framework.webhook.routing.stripe.service` = `App\Webhook\StripeRequestParser`.
2. **Parseur maison** (Symfony ne fournit pas de parseur Stripe), `extends AbstractRequestParser` :
   - matcher : `POST`, `Content-Type: application/json` ;
   - signature `Stripe-Signature` (`t=…,v1=…`, plusieurs `v1` possibles) : HMAC-SHA256 de `"{t}.{corps brut}"` avec `STRIPE_WEBHOOK_SECRET`, comparaison `hash_equals()`, **tolérance de 300 s** sur `t` (horloge `ClockInterface`) ; absence, format invalide ou écart → `RejectWebhookException(406)`, sans détail ;
   - `livemode: true` → rejet (mode test seulement) ;
   - **minimisation** : seul un sous-ensemble est gardé dans le `RemoteEvent` (identifiant `evt_…`, type, identifiants `cs_…`/`pi_…`/`re_…`, `metadata.commande`, `amount_total`, `currency`, `status`) ; jamais `customer_details` (email, nom, pays) : la charge utile passe par la file Messenger (`messenger_messages`) et pourrait finir dans la file des échecs.
3. **Consommateur** `#[AsRemoteEventConsumer('stripe')]` → service `App\Payment\Stripe\TraitementEvenementStripe`.

**Événements écoutés** (configurés dans le tableau de bord Stripe ; les autres reçoivent 202 et sont ignorés) :

| Événement | Traitement |
|---|---|
| `checkout.session.completed` | § 4.1 |
| `checkout.session.expired` | aucun changement ; journal `info` (la commande reste payable, l'expiration à 24 h s'en charge) |
| `refund.failed` (ou `charge.refund.updated` avec `status=failed`, à confirmer au lot 3) | journal `critical` (UUID de commande, `re_…`) ; traitement manuel, la commande reste `refunded` (ADR 0012 § 3 : `refunded` = « remboursement émis ») ; *événements retenus et journal précisés : amendement du 2026-12-14, point 22* |

`payment_intent.payment_failed` n'est pas écouté : Checkout affiche l'erreur et la cliente réessaie sur la même page. `charge.dispute.*` : sans objet en mode test.

#### 4.1 Traitement de `checkout.session.completed`

1. Lire `metadata.commande` (UUID valide, sinon journal `warning` et arrêt) ; commande introuvable → arrêt.
2. **Relire le PaymentIntent par l'API** (la charge utile signée n'est qu'un signal) : `status`, `amount`, `amount_capturable`, `currency`, `metadata.commande`, `livemode`.
3. Contrôles : `currency === 'eur'`, `metadata.commande` identique, `amount === Order::getTotalInCents()` (entiers, comparaison stricte). Écart → journal `critical`, libération de l'autorisation, aucune transition.
4. `OrderPaymentService::payer($order, new PaiementAutorise(Passerelle::Stripe, 'pi_…', montant))` : le contexte `OrderContext::PAIEMENT` atteint `completed.pay`, où un écouteur de **capture** (priorité 0 : après quota 20 et stock 10, avant l'email −10) appelle l'API (`capture`, clé d'idempotence `capture-<uuid de commande>`, *devenue `capture-<pi>` : amendement du 2026-12-14, point 10*) ; `setMarking(Paid)` pose la passerelle et la référence (§ 5).
5. Selon le résultat :

| Résultat | Suite |
|---|---|
| `Paid` | rien (capture faite dans la transaction) |
| `AlreadyProcessed` et `paymentReference` === ce `pi_…` | rien (événement rejoué) |
| `AlreadyProcessed` sinon (commande annulée, expirée, payée par une autre session) | libération de l'autorisation (`cancel` du PaymentIntent, clé `cancel-<pi>`) ; *PaymentIntent déjà `succeeded` : remboursement automatique (amendement du 2026-12-14, point 23)* |
| `OutOfStock` (commande annulée, motif `rupture_de_stock`, email existant) | libération de l'autorisation |
| `QuotaExceeded` | libération ; commande toujours payable ; journal `info` |
| capture refusée (`CaptureRefuseeException`, nouveau `PaymentOutcome::CaptureRefused`) | transaction annulée, EntityManager réinitialisé ; commande toujours payable ; journal `error` |
| capture à issue incertaine (`PaymentOutcome::CaptureIncertaine`) | *ajouté par l'amendement du 2026-12-14, point 9* |

6. **Idempotence et ordre** : pas de table des événements traités ; l'état de la commande sous le verrou d'`OrderTransitioner` et les clés d'idempotence suffisent (un rejeu retrouve `paid` et la même référence). Les événements d'une même session ne se contredisent pas ; ceux de sessions différentes sont arbitrés par l'état.
7. **Capture faite mais transaction annulée** (erreur SQL à la validation) : la commande reste `pending_payment` alors que l'argent est pris ; le message est rejoué par Messenger (ou Stripe renvoie l'événement) ; au rejeu, le PaymentIntent est `succeeded` avec `amount_received` = total : l'écouteur de capture **considère la capture acquise** au lieu d'échouer. ~~Journal `critical` si les nouveaux essais s'épuisent.~~ *Pas de journal écrit à la main : l'exception remonte (amendement du 2026-12-14, point 8).*

**Traitement asynchrone** : `ConsumeRemoteEventMessage` routé sur `async` en préproduction (réponse 202 immédiate, l'appel à Stripe et le verrou ne bloquent pas la requête de Stripe ; nouvel essai par Messenger, puis file `failed`) ; `sync` en dev et en test. En cas d'échec définitif, Stripe renvoie aussi l'événement pendant 3 jours si la réponse n'est pas 2xx — ce qui n'arrive pas en asynchrone : la file `failed` (purgée à 30 jours) et le journal `critical` sont la trace.

**Sécurité de la route** : pare-feu dédié `webhook` (`pattern: ^/webhook/`, `stateless: true`, `security: false`), aucune session, aucun cookie ; **pas de CSRF** (aucun formulaire ; l'authenticité vient de la signature) ; limiteur `webhook_stripe` par IP (120/min, `sliding_window`, réponse 429 → Stripe réessaie) dans un écouteur de requête dédié ; nginx : `location = /webhook/stripe` avec `client_max_body_size 256k` ; pas de liste blanche d'IP Stripe (liste mouvante, la signature suffit). Journaux : jamais le corps, l'en-tête `Stripe-Signature`, un email ou un nom ; UUID de commande, identifiants Stripe (`evt_`, `cs_`, `pi_`, `re_`) et montants seulement ; exceptions réduites à leur classe (`RegleJournauxTest`, `MasqueDonneesPersonnellesProcessor`). *Réalisé plus strictement : `pi_…`, `evt_…` et `re_…` avec l'UUID de commande, sans montant ni `cs_…` ; les montants ne figurent que dans les messages de webhook en attente ou en échec (amendement du 2026-12-14, point 31, B1).*

### 5. Page de retour : affichage, ou réconciliation par l'API

`success_url` ne prouve rien : n'importe qui peut l'appeler. Deux options :

| Option | Page `GET /commande/{id}/paiement-termine?session_id=…` (`ORDER_VIEW`, 404 sinon) |
|---|---|
| A — Webhook seul | affiche l'état de la commande : « payée » ou « paiement en cours de confirmation, actualisez dans un instant » |
| **B — Webhook + réconciliation** | si la commande est encore `pending_payment` : relit la session **par l'API** (`session_id` au format `cs_test_…`, `metadata.commande` === l'UUID de la route, sinon rien), puis appelle **le même** `TraitementEvenementStripe` qu'au § 4.1 ; affiche le résultat |

**Recommandé : B.** Le résultat est immédiat pour la cliente, le développement fonctionne sans Stripe CLI, et rien n'est cru sur parole (seule l'API fait foi ; tout est idempotent). Le webhook reste la garantie si l'onglet est fermé. Contrepartie : un GET à effet (capture) déclenché par la redirection de Stripe, sans risque de forgerie (il ne peut que capturer une autorisation réelle de la même commande). Sur ce GET, la réconciliation est sautée si la commande n'est plus en attente (pas d'appel réseau à chaque affichage).

`cancel_url` : `GET /commande/{id}/paiement-interrompu` : flash « paiement interrompu, aucun montant débité » et redirection 303 vers le détail (bouton « Payer » et « Annuler cette commande » de l'ADR 0012) ; aucune transition.

### 6. Données et contrat

**Migration** (agent `migrations`), table `customer_order` seulement, colonnes nullables, aucun remplissage :

| Propriété | Colonne | Type | Règle |
|---|---|---|---|
| `paymentGateway` | `payment_gateway` | `VARCHAR(16)` `enumType: Passerelle` nullable | posée une fois par `setMarking(Paid)` depuis `OrderContext::PAIEMENT` |
| `paymentReference` | `payment_reference` | `VARCHAR(255)` nullable, index unique `UNIQ_CUSTOMER_ORDER_PAYMENT_REFERENCE` | idem (`pi_…` pour Stripe, `SIMU-PAY-<uuid>` pour la simulation ; Stripe garantit au plus 255 caractères) |

- Pas de colonne pour la session Checkout : une session par clic, les sessions abandonnées expirent seules, et une session payée tardivement est libérée par le § 4.1. *Données conservées avec la commande : `pi_…` (`payment_reference`) et `re_…` (référence de remboursement) ; `cs_…` jamais conservé (amendement du 2026-12-14, point 31, B1).*
- Commandes payées avant la migration et commandes de démo (`SANS_EFFETS`) : colonnes nulles → considérées comme simulées.
- Enum `App\Payment\Passerelle` (`Simulee = 'fake'`, `Stripe = 'stripe'`), lue depuis `PAYMENT_GATEWAY` ; objet `readonly` `App\Payment\PaiementAutorise` (passerelle, référence, montant en centimes). Contrôle dans `setMarking(Paid)` : montant === total, sinon `\LogicException`.

**Contrat** `PaymentGatewayInterface` :

- `startPayment(Order): string` inchangé en signature ; peut lever `App\Exception\PaiementIndisponibleException` (message traduisible, sans détail technique : Stripe injoignable, montant hors plafond). Appelants : `CheckoutController::valider()` (commande créée : flash et redirection vers le détail, d'où la cliente réessaie) et `app_commande_payer` (flash et retour au détail). Seule modification de ces contrôleurs : intercepter cette exception.
- `refund(Order): Remboursement` inchangé.
- **Aiguillage** : l'alias `PaymentGatewayInterface` pointe vers `App\Payment\PasserelleDePaiement` (composite) : `startPayment()` délègue à la passerelle active (`PAYMENT_GATEWAY`) ; `refund()` délègue à **la passerelle qui a encaissé** (`Order::getPaymentGateway()`, nulle = simulée). Une commande payée en simulation reste remboursée en simulation après une bascule vers Stripe (aucun argent à rendre). Implémentations `FakePaymentGateway` et `App\Payment\Stripe\StripePaymentGateway`, sans `#[AsAlias]`, réunies par `#[AutowireLocator]`.
- **Liste blanche B4** dans le composite, pour toute passerelle : URL relative commençant par `/` (pas `//` ni `/\`), ou `https://` avec un hôte de `app.paiement.hotes_autorises` (`[checkout.stripe.com]`) ; sinon `\LogicException`. Ferme le point ouvert B4.

### 7. Remboursement réel

`StripePaymentGateway::refund()` (contrat ADR 0012 § 3, appelé sous le verrou par `OrderRefundGatewaySubscriber`, inchangé) :

- `POST /v1/refunds` avec `payment_intent` = `paymentReference`, **sans montant** (total), clé d'idempotence `refund-<uuid de commande>` (annoncée par le contrat) ; délai 10 s ;
- réponse `succeeded` ou `pending` → `Remboursement('re_…', amount)` (montant contrôlé par l'abonné existant) ; `failed`, `canceled` ou erreur 4xx → `RemboursementRefuseException` (flash d'erreur du back-office, état inchangé) ; délai dépassé ou 5xx après nouvel essai → `RemboursementRefuseException` aussi (l'administratrice recommence : sans danger grâce à la clé) ; *statuts, issue incertaine et nombre d'essais précisés : amendement du 2026-12-14, points 18 et 19 ; `metadata[commande]` envoyée aussi : point 20* ;
- les clés d'idempotence de Stripe expirent après 24 h : au-delà, la machine à états (`refunded` terminal, verrou) empêche seule un second remboursement ; un remboursement fait chez Stripe mais dont la transaction a échoué est détecté au nouvel essai par la clé (dans les 24 h) ou à la main (journal `critical` existant). *Au-delà de 24 h, la commande reste bloquée : risque ajouté, amendement du 2026-12-14, point 21.*
- Textes : `ApercuRemboursement` et l'email `commande_remboursee.simule` deviennent conditionnels à la passerelle de la commande (« remboursement simulé » ou « remboursement émis en mode test Stripe, aucun argent réel ») ; fr/en/ja. *Textes retenus : amendement du 2026-12-14, point 25.*

**Annulation et expiration** : rien à faire chez Stripe (pas de session stockée ; l'autorisation tardive est libérée au § 4.1). `app:commandes:expirer` inchangée.

### 8. Client HTTP : `HttpClient` de Symfony ou SDK officiel

| Option | Pour | Contre |
|---|---|---|
| **A — `HttpClient` (client à portée `stripe.client`) + adaptateur maison `App\Payment\Stripe\StripeApi`** (6 appels : créer et lire une session, lire, capturer et annuler un PaymentIntent, créer un remboursement) | aucune dépendance nouvelle ; tests sans réseau par `MockHttpClient` (requêtes et réponses vérifiées) ; délais, nouveaux essais et journalisation de Symfony ; PHPStan niveau 6 sur des types à nous ; même outillage que `JetonApiGithubHttpClient` | encodage `application/x-www-form-urlencoded` des tableaux imbriqués et vérification de signature à écrire et tester (≈ 30 lignes, vecteurs de test), version d'API à épingler soi-même |
| B — `stripe/stripe-php` | officiel, signature (`Webhook::constructEvent`), objets typés, nouvelles tentatives intégrées | client curl propre, non substituable par `MockHttpClient` (il faut quand même un adaptateur pour tester) ; grosse dépendance mise à jour très souvent (Dependabot) ; types en `StripeObject` dynamiques |

**Recommandé : A.** Configuration : `base_uri: https://api.stripe.com`, `auth_bearer: '%env(STRIPE_SECRET_KEY)%'`, en-tête `Stripe-Version` **épinglé** (version courante relevée au lot 1 et notée dans l'ADR par amendement), `timeout: 5`, `max_duration: 10` ; `retry_failed` (2 essais, 429/500/502/503/504) **seulement sur des requêtes portant `Idempotency-Key`** (toutes les écritures en portent : `checkout-<uuid>-<aléa>`, `capture-<uuid>`, `cancel-<pi>`, `refund-<uuid>`). *Version, nouveaux essais et clé de capture réalisés autrement : amendement du 2026-12-14, points 1, 2, 10 et 15.* Erreurs HTTP traduites en exceptions du domaine ; jamais le corps de réponse dans un journal.

### 9. Bascule, secrets et refus du mode réel

- `PAYMENT_GATEWAY=fake|stripe` ; valeur inconnue → erreur au démarrage (`Passerelle::from()` dans un service fabriqué une fois). Condition de route `passerelle_stripe` (même mécanisme que `passerelle_simulee`) pour `paiement-termine` ; `paiement-interrompu` reste actif (inoffensif) ; route du webhook toujours présente, le parseur refusant tout (404) si Stripe n'est pas actif.
- **Valeur par défaut `fake`** en dev, en test, en CI et en préproduction (§ 14 question 6) : la préproduction passe à `stripe` par `deploiement.env` (`compose.prod.yaml` : `PAYMENT_GATEWAY: ${PAYMENT_GATEWAY:-fake}` au lieu de la valeur fixe).
- Secrets : `STRIPE_SECRET_KEY` — **clé restreinte `rk_test_…` recommandée** (droits : Checkout Sessions et PaymentIntents en écriture, Refunds en écriture, rien d'autre), `sk_test_…` toléré —, `STRIPE_WEBHOOK_SECRET` (`whsec_…`) ; aucune clé publique (Checkout hébergé). Dans `.env` : variables présentes et **vides** ; valeurs réelles dans `.env.local` (dev) et `secrets.env` 0600 (préproduction) ; jamais dans le dépôt, la CI, une fiche ou un échange avec Claude (l'utilisatrice les saisit elle-même).
- **Refus du mode réel**, à trois niveaux : `StripeApi` refuse toute clé qui ne commence pas par `sk_test_` ou `rk_test_` (exception avant tout appel) ; l'entrypoint de production refuse de démarrer si `PAYMENT_GATEWAY=stripe` et que la clé est vide, `sk_live_`/`rk_live_`, ou que le secret de webhook est vide ; le parseur rejette `livemode: true`, et les contrôles du § 4.1 aussi. *Entrypoint plus strict (liste blanche `sk_test_`/`rk_test_` et `whsec_`, passerelle limitée à `fake`/`stripe`) : amendement du 2026-12-14, point 27.*

### 10. CSP, redirections, hôtes

- `form-action: ['self', 'https://checkout.stripe.com']` (Chrome applique `form-action` aux redirections qui suivent l'envoi d'un formulaire ; la redirection 303 de `valider` et de `payer` en relève). Aucun autre changement (`script-src`, `frame-src`, `connect-src` intacts). Ajout permanent, sans condition sur la passerelle (configuration statique de nelmio ; risque négligeable).
- Redirections sortantes validées par la liste blanche du § 6 (B4).
- `trusted_hosts` : inchangé ; `success_url`/`cancel_url` construites sur `DEFAULT_URI` (préproduction : `https://<domaine>`).
- Nginx : `location = /webhook/stripe` (taille du corps) ; les en-têtes de sécurité restent inclus. *Stripe CLI et `default_server` 444 : question levée, amendement du 2026-12-14, point 26.*

### 11. Développement local, tests et CI

- **Stripe CLI** : service `stripe-cli` dans `compose.yaml` sous `profiles: [stripe]` (jamais lancé par défaut ni en CI), image `stripe/stripe-cli` épinglée par digest, `listen --forward-to http://nginx/webhook/stripe` avec un en-tête `Host: localhost` (le `default_server` de nginx répond 444 à un hôte inconnu : **à vérifier au lot 4**) ; *réalisé autrement : `network_mode: service:nginx` et `--forward-to http://localhost/webhook/stripe`, sans en-tête forcé ni repli sur l'hôte, amendement du 2026-12-14, point 26* ; clé lue dans `.env.local` (`docker compose --env-file .env.local --profile stripe up -d stripe-cli`) ; le secret `whsec_` affiché par la CLI se recopie dans `.env.local`. Installation sur l'hôte (`stripe listen --forward-to localhost:8000/webhook/stripe`) documentée comme variante. Avec la réconciliation du § 5 (option B), le parcours fonctionne même sans CLI.
- **Tests sans réseau** : `MockHttpClient` pour `StripeApi` (paramètres encodés, en-têtes `Authorization`, `Stripe-Version`, `Idempotency-Key`, traduction des erreurs) ; doublure de `StripeApi` pour les tests d'intégration et fonctionnels (substitution par `disableReboot()` puis `getContainer()->set()` avant toute fabrique, piège noté à l'étape 16) ; charges utiles de webhook **signées dans le test** avec un secret de test non sensible (`.env.test` : `STRIPE_WEBHOOK_SECRET=whsec_test_…`, `STRIPE_SECRET_KEY=sk_test_factice`) et `MockClock`.
- **CI** : aucune clé, `PAYMENT_GATEWAY=fake` ; les tests Stripe tournent quand même (doublures). Aucun test contre l'API réelle en CI ; un parcours manuel en mode test est fait par l'utilisatrice avec son compte (§ 12, lot 4).

### 12. Découpage en lots

Chacun : `dev-symfony` → (`migrations`) → `testeur` → `verificateur`.

1. **Socle et démarrage du paiement** : enum `Passerelle`, `PaiementAutorise`, composite `PasserelleDePaiement` et liste blanche B4, `PaiementIndisponibleException`, route `app_commande_payer` (POST, CSRF, quota, limiteur) et formulaire du détail, client `stripe.client` et `StripeApi` (session), `StripePaymentGateway::startPayment()` (capture manuelle, langue, métadonnée, plafond), refus des clés `live`, pages `paiement-termine` (affichage seul à ce lot) et `paiement-interrompu`, CSP `form-action`, variables vides dans `.env`, valeurs factices dans `.env.test` ; `migrations` (deux colonnes) ; textes fr/en/ja.
2. **Webhook et paiement** : `symfony/webhook` + `symfony/remote-event`, routage et pare-feu, `StripeRequestParser` (signature, tolérance, `livemode`, minimisation), consommateur, `TraitementEvenementStripe` (§ 4.1), écouteur de capture, `PaymentOutcome::CaptureRefused`, contexte `OrderContext::PAIEMENT` et `setMarking(Paid)`, routage Messenger, limiteur `webhook_stripe`, nginx, réconciliation de la page de retour (si option B) → `testeur` → **`auditeur-securite` (obligatoire)** → `dev-symfony` si besoin → `verificateur`.
3. **Remboursement réel** : `StripePaymentGateway::refund()`, aiguillage du remboursement par passerelle de la commande, `refund.failed`, textes conditionnels (back-office, email) → `testeur` → `verificateur`.
4. **Outillage, préproduction et documentation** : service `stripe-cli` (profil), `compose.prod.yaml` (`${PAYMENT_GATEWAY:-fake}`), entrypoint, `secrets.env.exemple`, bandeau et pages légales (Stripe comme sous-traitant si actif, trois langues), `vps-preprod.md` (création du point de terminaison webhook dans le tableau de bord, événements, secret), `docker-setup.md`, schéma, vue d'ensemble → `auditeur-securite` (court : secrets, entrypoint, CSP) → `redacteur-docs` → `verificateur` ; puis **parcours manuel par l'utilisatrice** en mode test (carte `4242…` acceptée, `4000 0000 0000 9995` refusée, 3-D Secure `4000 0027 6000 3184`, remboursement, rupture de stock simulée).

### 13. Tests

- **Unitaires** : signature (valide, plusieurs `v1`, mauvais secret, `t` hors tolérance des deux côtés, en-tête absent ou malformé, corps modifié) ; minimisation du `RemoteEvent` ; liste blanche (relatif, `//hote`, `/\`, `http://`, hôte voisin `checkout.stripe.com.evil`) ; refus des clés `live` ; construction des lignes (somme, plafond, langue) ; `Passerelle::from()` ; `setMarking(Paid)` (référence posée une fois, montant incohérent).
- **`StripeApi` par `MockHttpClient`** : chaque appel (méthode, chemin, paramètres encodés, en-têtes), 4xx/5xx/délai, nouvel essai seulement avec clé d'idempotence.
- **Intégration** : § 4.1 complet avec doublure de `StripeApi` — paiement nominal (stock décrémenté, capture appelée une fois, référence enregistrée, email), rejeu (aucune seconde capture), commande annulée ou expirée (libération), rupture (annulation + libération), quota (libération, commande payable), montant ou devise faux (aucune transition), capture refusée (rollback, EntityManager utilisable), capture déjà faite au rejeu (acceptée), deuxième session payée (libération) ; remboursement Stripe et simulé selon la passerelle de la commande ; migration (`migrate`, `schema:validate`).
- **Fonctionnels** : `POST /webhook/stripe` (202 signé, 406 non signé, `livemode`, 429 au-delà du limiteur, aucune session ni cookie posés) ; bouton « Payer » (CSRF faux ou absent, commande d'une autre en 404, payée, reconnexion exigée, quota, 303 vers `checkout.stripe.com` avec Stripe et vers `/paiement/{id}` en simulation) ; page de retour (réconciliation, `session_id` d'une autre commande ignoré) ; `paiement-interrompu` ; en-tête CSP ; routes du paiement simulé en 404 quand Stripe est actif ; trois langues.
- **Architecture** : aucun appel à `startPayment()` hors POST (recherche dans `src/Controller`) ; `RegleJournauxTest` couvre `src/Payment` et `src/Webhook`.
- **Durée** : ≈ 90 à 120 tests de plus (≈ +8 %) ; suite toujours en trois blocs, à mesurer par `verificateur`.

## Invariants préservés

- **Centimes entiers** partout (`unit_amount`, `amount`, contrôles stricts) ; aucun `float`, y compris au décodage JSON (les montants Stripe sont des entiers ; refus d'un non-entier).
- **Transitions par le workflow seulement**, via `OrderTransitioner` sous verrou ; `pay` appliquée uniquement après relecture du PaymentIntent par l'API ; aucun `setStatus()`, données posées par `setMarking()` depuis le contexte, une seule fois ; pas de `readonly` sur les nouvelles propriétés d'entité (enum et chaîne nullable posées après construction).
- **UUIDv7** inchangés ; l'UUID de commande est la seule donnée de la boutique envoyée en métadonnée.
- **Snapshot `OrderItem`** : seule source des lignes envoyées à Stripe.
- **`PaymentGatewayInterface`** : contrôleurs indépendants de la passerelle après le lot 1.
- **CSP** : aucun script, cadre ni connexion tiers ; seul `form-action` s'élargit.
- Langues fr/en (britannique)/ja ; back-office en français.

## Risques

- **Signature mal vérifiée** (code maison) : vecteurs de test, audit obligatoire au lot 2.
- **Capture réussie, transaction annulée** : rejeu idempotent (§ 4.1, point 7) ; ~~journal `critical` si les essais s'épuisent~~ *l'exception remonte si la relecture est impossible (amendement du 2026-12-14, points 8 et 9)*.
- **Verrou de la commande tenu pendant un appel à Stripe** (capture, remboursement) : délais 5 s / 10 s par essai ; ~~en asynchrone, aucune requête de cliente n'attend~~ *capture en 2 essais au plus, verrou tenu ≈ 20 s au pire ; la réconciliation de la page de retour fait attendre la cliente, bornée par le limiteur `paiement_retour` (amendement du 2026-12-14, points 11 et 15)*.
- **Comportement exact de Checkout à capture manuelle** (`payment_status`, événement) : à vérifier au lot 2 ; la décision s'appuie sur le statut du PaymentIntent. *Traité (amendement du 2026-12-14, point 5), à confirmer au parcours manuel du lot 4.*
- **Remboursement fait chez Stripe, transaction locale annulée, nouvel essai après 24 h** : *ajouté par l'amendement du 2026-12-14, point 21* — la clé `refund-<uuid>` a expiré, Stripe répond 4xx (`charge_already_refunded`), la commande reste bloquée ; vérification dans le tableau de bord Stripe et traitement manuel (non géré en mode test).
- **Paiement encaissé sur une commande qui ne peut plus l'être** (annulée, expirée, rupture, quota, autre session) : *remboursé automatiquement ; échec = journal `critical` et remboursement à la main (amendement du 2026-12-14, point 23)*.
- ~~**Stripe CLI derrière le `default_server` 444** : à vérifier au lot 4 (repli : CLI sur l'hôte).~~ *Levé : la CLI partage le réseau de nginx et appelle `localhost` (amendement du 2026-12-14, point 26).*
- **Clé Stripe visible par `docker inspect`** en dev : *risque accepté, comme les autres secrets (ADR 0009) ; rappelé par l'amendement du 2026-12-14, point 31*.
- **Version d'API Stripe** : épinglée ; montée volontaire, testée par les doublures et le parcours manuel.
- **Données personnelles** : Stripe collecte l'email et les données de carte (en mode test, seules les cartes de test sont acceptées : un vrai numéro est refusé par Stripe) ; transfert possible hors UE (Stripe, États-Unis) ; ~~pages légales à compléter (lot 4)~~ *pages légales complétées (amendement du 2026-12-14, point 29) ; Stripe cité s'il est actif **ou** si une commande a été payée par Stripe, identifiants présentés comme pseudonymes (point 31, B2 et B3)*.
- **Plafond Stripe** (999 999,99 € par paiement) : refus propre au démarrage ; en préproduction, le quota (3 exemplaires) le tient à distance.
- **Dépendance réseau en préproduction** : Stripe injoignable → `PaiementIndisponibleException`, commande payable plus tard ; retour à `fake` possible par `deploiement.env`.

## Conséquences

- Le site peut encaisser en **mode test Stripe** sans script tiers, sans clé publique et sans donnée de carte ; la passerelle simulée reste la valeur par défaut et le filet de la CI.
- Point ouvert B4 fermé ; l'email de confirmation de paiement reste dans la transaction du `pay` (inchangé ; en préproduction il est mis en file Doctrine, donc annulé avec elle).
- `customer_order` gagne deux colonnes ; le graphe `order_process` et `OrderStatus` ne changent pas.
- Deux dépendances Symfony (`symfony/webhook`, `symfony/remote-event`) ; aucune dépendance tierce.
- L'ADR 0012 § 3 (« Stripe ajoutera `payment_intent_id` ») est réalisée sous le nom `payment_reference` ; l'ADR 0009 (`PAYMENT_GATEWAY` fixé à `fake`) est amendée à l'acceptation.

## Alternatives écartées

- **Payment Element** : § 1 (script tiers, CSP élargie, JavaScript et clé publique).
- **Capture automatique et remboursement compensatoire** : § 3.
- **Transition `pay` sur la seule foi de `success_url`** : falsifiable.
- **Table des événements Stripe traités** : l'état sous verrou et les clés d'idempotence suffisent ; à reconsidérer si un journal d'audit des paiements est demandé.
- **Colonne de session Checkout et réutilisation de la session ouverte** : moins d'appels, mais un état de plus à tenir et à expirer ; une session par clic, bornée par le limiteur, est plus simple.
- **Expiration active des sessions Stripe à l'annulation** (`/v1/checkout/sessions/{id}/expire`) : exigerait la colonne précédente ; la libération de l'autorisation couvre le cas.
- **SDK `stripe/stripe-php`** : § 8.
- **Liste blanche des IP de Stripe** : liste mouvante, protection redondante avec la signature.
- **Webhook traité en synchrone en préproduction** : verrou et appel API pendant la requête de Stripe ; nouvel essai moins maîtrisé.
- **Nouvel état `authorized`** dans le workflow : l'autorisation n'a de sens que le temps du webhook ; pas d'état durable à montrer.

## 14. Décisions à faire valider par l'utilisatrice

Choix produit encore ouverts et **non tranchés ici** : l'activation de Stripe sur la démo publique dépend d'un compte Stripe à créer par l'utilisatrice (mode test, sans activation du compte), et la mention de Stripe dans les pages légales relève de son rôle d'éditrice.

1. **Stripe Checkout hébergé** plutôt que le Payment Element intégré ? — *Recommandé : Checkout (aucun script tiers, CSP quasi inchangée, `startPayment()` inchangé).*
2. **Bouton « Payer » en POST** (route `app_commande_payer`, CSRF, contrôle du quota, limiteur 20/h) à la place du lien calculé à l'affichage du détail ? — *Recommandé : oui (nécessaire : sinon une session Stripe par affichage).*
3. **Capture manuelle** (autorisation, puis capture seulement si stock et quota sont bons ; sinon autorisation libérée) ? — *Recommandé : oui, plutôt qu'un débit immédiat suivi d'un remboursement.*
4. **Page de retour** : réconciliation par l'API en plus du webhook (B), ou webhook seul (A) ? — *Recommandé : B (résultat immédiat, développement sans Stripe CLI, rien n'est cru sur parole).*
5. **Client HTTP** : `HttpClient` de Symfony avec un petit adaptateur maison, ou SDK `stripe/stripe-php` ? — *Recommandé : `HttpClient`.*
6. **Passerelle par défaut** : `fake` en dev, test, CI **et préproduction**, Stripe activable dans `deploiement.env` une fois le compte créé ? — *Recommandé : oui ; à rediscuter quand le VPS existera.*
7. **Webhook asynchrone** en préproduction (Messenger, worker existant), synchrone en dev et test ? — *Recommandé : oui.*
8. **Événements écoutés** : `checkout.session.completed`, `checkout.session.expired`, échec de remboursement ; rien d'autre ? — *Recommandé : oui.*
9. **Email de la cliente non transmis** à Stripe (`customer_email` absent ; Stripe le demande sur sa page) ? — *Recommandé : oui (minimisation) ; le transmettre éviterait une saisie.*
10. **Clé restreinte `rk_test_`** (droits minimaux) plutôt que la clé secrète complète `sk_test_` ? — *Recommandé : oui ; `sk_test_` reste accepté.*
11. **Session Checkout valable 1 heure** (minimum Stripe : 30 minutes, maximum : 24 heures) ? — *Recommandé : 1 heure.*
12. **Stripe CLI** en conteneur sous un profil Compose (`stripe`), avec l'installation sur l'hôte en variante ? — *Recommandé : oui.*
13. **Audit de sécurité obligatoire** après le lot 2 (webhook) et **court** après le lot 4 (secrets, entrypoint, CSP) ? — *Recommandé : oui.*
14. **Découpage en quatre lots** (socle et démarrage ; webhook et paiement ; remboursement ; outillage, préproduction et documentation), étape 17 de `PLAN.md` ? — *Recommandé : oui.*

## 15. Réponses de l'utilisatrice (2026-12-14)

Toutes les recommandations du § 14 sont **retenues** :

1. **Stripe Checkout hébergé** (pas de Payment Element, aucun script tiers).
2. **Bouton « Payer » en POST** (`app_commande_payer` : CSRF, quota, limiteur 20/h) à la place du lien calculé à l'affichage.
3. **Capture manuelle** : autorisation, puis capture seulement si l'état, le stock et le quota le permettent ; sinon autorisation libérée.
4. **Page de retour avec réconciliation par l'API** (option B du § 5), en plus du webhook.
5. **`HttpClient` de Symfony** avec l'adaptateur `StripeApi` (pas de SDK `stripe/stripe-php`).
6. **`fake` par défaut** en dev, test, CI **et préproduction** ; Stripe activable par `PAYMENT_GATEWAY=stripe` dans `deploiement.env` (`compose.prod.yaml` : `${PAYMENT_GATEWAY:-fake}`, ADR 0009 amendement 11) ; à rediscuter quand le VPS existera.
7. **Webhook asynchrone** en préproduction (Messenger, worker existant), synchrone en dev et test.
8. **Trois événements** écoutés : `checkout.session.completed`, `checkout.session.expired`, échec de remboursement ; rien d'autre.
9. **Email de la cliente non transmis** à Stripe (`customer_email` absent).
10. **Clé restreinte `rk_test_` recommandée**, `sk_test_` acceptée ; clés `live` refusées.
11. **Session Checkout valable 1 heure.**
12. **Stripe CLI** en conteneur sous le profil Compose `stripe`, installation sur l'hôte en variante.
13. **Audit de sécurité obligatoire après le lot 2** (webhook) et **court après le lot 4** (secrets, entrypoint, CSP).
14. **Quatre lots** (§ 12), étape 17 de `PLAN.md`.

**Restent ouverts (choix produit, non tranchés par cette ADR)** : création d'un compte Stripe en mode test par l'utilisatrice ; activation de Stripe sur la démo publique ; mention de Stripe comme sous-traitant dans les pages légales (rôle d'éditrice). Tant qu'ils ne sont pas tranchés, la préproduction reste en `fake`.

## Amendements

### 2026-12-14 — écarts et décisions des lots 1 à 4

Réalisé différemment ou décidé après l'acceptation (lot 1 : commit `39f014a` ; lot 2 : `5fff8d7` ; lot 3 : `496a532` ; lot 4 : committé après l'amendement).

**Lot 1**

1. **Version d'API** (§ 8) : en-tête `Stripe-Version` épinglé à `2026-11-18.endive`, dernière version stable publiée sur `https://docs.stripe.com/upgrades`, relevée le 2026-12-14.
2. **Nouveaux essais** (§ 8) : pas de `retry_failed` dans la configuration du client `stripe.client`. `StripeApi` rejoue lui-même, **seulement les lectures et les écritures portant une `Idempotency-Key`** (même clé à chaque essai), sur erreur réseau, 429 ou 5xx, **jamais sur 4xx**, sans délai entre essais. Nombre d'essais : point 15.
3. **Doublure en test** (§ 11) : doublure statique `DoublureStripeApi`, déclarée sous `when@test`.

**Lot 2, points techniques**

4. **Type d'événement non écouté** (§ 4) : réponse 202 et événement ignoré ; un rejet ferait réessayer Stripe. Format accepté : point 13.
5. **`payment_status` de la session non utilisé** (§ 3, point technique ; § Risques) : seuls `session.status === 'complete'` et le statut du PaymentIntent relu par l'API font foi. **À confirmer au parcours manuel** du lot 4.
6. **`session_id` de la page de retour** (§ 5) : lu sans `#[MapQueryParameter]` ; une valeur invalide donne une 404.
7. **Paiement simulé** (§ 6) : enregistre aussi `payment_gateway = fake` et `payment_reference = SIMU-PAY-<uuid de commande>`.
8. **Lecture impossible au traitement** (§ 4.1, point 7 ; § Risques) : pas de journal `critical` « essais épuisés » écrit à la main ; l'exception remonte et le nouvel essai revient à Messenger (asynchrone) ou à Stripe (réponse non 2xx).

**Audit du lot 2 (2026-12-14)** : aucune faille critique ni haute. Corrections décidées par l'utilisatrice.

9. **M1, capture à issue incertaine** (statut 0, réponse 200 illisible, 429, ≥ 500) : corrigé. Nouveau `PaymentOutcome::CaptureIncertaine` : après l'annulation de la transaction, relecture du PaymentIntent ; s'il est `succeeded` et conforme, rejeu du `pay` en `dejaCapture` ; sinon la commande reste payable. Relecture impossible : l'exception remonte (point 8). Le `cancel` n'est **jamais tenté sur un PaymentIntent `succeeded`** : journal `critical` ; remboursement automatique au lot 3.
10. **M2, clé d'idempotence de capture** (§ 4.1, point 4 ; § 8) : corrigé, `capture-<pi>` au lieu de `capture-<uuid de commande>`.
11. **M3, réconciliation de la page de retour** (§ 5) : corrigé, limiteur `paiement_retour` (10/min/compte) ; au-delà, l'état de la commande est affiché sans réconciliation (pas de 429).
12. **B1, nginx de dev** : corrigé, webhook en FastCGI direct, la limite de 256 Kio s'appliquant aussi aux corps en `chunked`.
13. **B3, types d'événements** : corrigé, après une signature valide, tout type au format `[a-z0-9_.]{1,100}` est accepté et ignoré s'il n'est pas écouté.
14. **B2, remboursement Stripe impossible avant le lot 3** : **ne pas activer Stripe en préproduction avant le lot 3** (noté dans `PLAN.md`). *Levé côté code au lot 3 : point 24.*
15. **B4, durée du verrou** (§ Risques) : corrigé, la capture fait **2 essais au plus** (lectures et autres écritures : 3) ; verrou de la commande tenu ≈ 20 s au pire (2 × `max_duration` 10 s).
16. **B5, 404/406 révélant l'activation de Stripe** : **accepté**.
17. **Regex de validation** (anomalie relevée par `testeur`) : toutes les expressions de validation se terminent par `\z` (et non `$`, qui accepte un saut de ligne final), y compris la redirection après connexion et le montant saisi en back-office.

**Lot 3 (2026-12-14)**

18. **Statuts du remboursement** (§ 7) : `pending` est accepté comme `succeeded` (`Remboursement('re_…', montant)`) ; `requires_action`, `canceled`, `failed` et toute 4xx valent refus : `RemboursementRefuseException`, transaction annulée, état inchangé, EntityManager réinitialisé, message d'erreur à l'administratrice.
19. **Issue incertaine** (§ 7, § 8) : erreur réseau, délai dépassé, 429, 5xx après les essais ou 2xx illisible = refus propre, **sans relecture** du remboursement ; **3 essais** sous la même clé `refund-<uuid de commande>`. L'administratrice peut recommencer sans double remboursement pendant 24 h (durée de vie de la clé chez Stripe).
20. **Métadonnée** (§ 7) : `metadata[commande]` (UUID de commande) est envoyée aussi à la création du remboursement, pour relier un événement d'échec à la commande.
21. **Risque ajouté** (§ 7, § Risques) : au-delà de 24 h, si Stripe a remboursé mais que la transaction locale a échoué, un nouvel essai reçoit une 4xx (`charge_already_refunded`) et la commande reste bloquée ; vérification dans le tableau de bord Stripe et traitement manuel (non géré en mode test).
22. **Événement d'échec de remboursement** (§ 4) : `refund.failed`, ainsi que `charge.refund.updated` et `refund.updated` **seulement si le statut vaut `failed`** ; journal `critical` (`re_…`, `pi_…`, UUID de commande, identifiant d'événement), aucune transition, aucune lecture d'API. Événements à cocher dans le tableau de bord Stripe : `checkout.session.completed`, `checkout.session.expired`, `refund.failed` (et `charge.refund.updated` par prudence) ; à décrire au lot 4 dans `vps-preprod.md` et **à confirmer au parcours manuel**.
23. **Remboursement automatique** (§ 4.1 ; remplace le journal `critical` provisoire du point 9, M1) : un PaymentIntent `succeeded` sur une commande annulée, expirée, en rupture, au quota dépassé ou déjà payée par une autre session est remboursé (clé `refund-<pi>`), **sans transition** de la commande ; succès = journal `warning` ; échec = journal `critical`, sans exception ni nouvel essai (remboursement à faire à la main).
24. **B2 levé côté code** (point 14) : le remboursement Stripe existe ; l'activation en préproduction attend encore le lot 4 (outillage, préproduction, pages légales) et les choix produit ouverts.
25. **Textes** (§ 7) : back-office en français seulement (« Le remboursement réel est demandé à Stripe (mode test : aucun argent réel ne bouge). ») ; email de remboursement Stripe avec la référence `re_…` et la mention du mode test, en fr/en/ja (japonais non relu par un locuteur natif).

**Lot 4 (2026-12-14)**

26. **Stripe CLI** (§ 11 ; § Risques ; *durci par le point 31, B4*) : service `stripe-cli` sous le profil Compose `stripe`, image `stripe/stripe-cli:v1.56.3` épinglée par digest (relevé le 2026-12-14), Dependabot limité aux correctifs. **`network_mode: service:nginx`** et `listen --forward-to http://localhost/webhook/stripe` : la requête porte `Host: localhost`, accepté par nginx et `trusted_hosts` ; **l'incertitude du `default_server` 444 est levée** (ni en-tête `Host` forcé, ni repli « CLI sur l'hôte » nécessaire ; l'installation sur l'hôte reste une variante). La CLI ne relaie que les événements du point 22 (`--events`). Garde du conteneur : clé `sk_test_`/`rk_test_` seulement, sinon arrêt ; `cap_drop: ALL`, `no-new-privileges`, `restart: "no"`.
27. **Préproduction** (§ 9 ; ADR 0009 amendements 11 et 12) : `PAYMENT_GATEWAY: ${PAYMENT_GATEWAY:-fake}` pour php et le worker, lu dans `deploiement.env` (vide = `fake`) ; clés dans `secrets.env` seulement. L'entrypoint de production refuse une passerelle autre que `fake`/`stripe` et, avec `stripe`, exige `STRIPE_SECRET_KEY` en `sk_test_`/`rk_test_` (liste blanche, au lieu du seul refus de `live`) et `STRIPE_WEBHOOK_SECRET` en `whsec_`, sans jamais afficher les valeurs ; double barrière avec `StripeApi`. Le worker `messenger:consume async` traite aussi `ConsumeRemoteEventMessage`.
28. **CI** (§ 11) : étape « Valider les fichiers Compose » (dev, profil `stripe`, production en `fake` et en `stripe` avec des valeurs factices) ; toujours aucune clé ni appel à Stripe.
29. **Application** (§ 6 ; § Conséquences) : variable globale Twig `passerelle_stripe` ; bandeau de démo propre à Stripe (carte de test `4242 4242 4242 4242`). Pages légales : Stripe (Stripe Payments Europe Limited, Irlande) cité comme sous-traitant ~~**seulement si Stripe est actif**~~ *si Stripe est actif ou si une commande a été payée par Stripe (point 31, B2)*, avec les données transmises, l'absence de donnée de la cliente envoyée par la boutique, les transferts possibles hors UE et la conservation des identifiants Stripe avec la commande *(précisée par le point 31, B1 et B3 : `pi_…` et `re_…` seulement, présentés comme pseudonymes)*. Textes à relire par l'utilisatrice (français, qui fait foi, et anglais ; japonais non relu par un locuteur natif). Le choix produit « Stripe sur la démo publique » reste ouvert : sans lui, la préproduction reste en `fake` et les pages légales ne citent pas Stripe *(sauf commande déjà payée par Stripe : point 31, B2)*. Le bandeau, lui, reste lié à la seule passerelle active.
30. **Reste au parcours manuel de l'utilisatrice** : `payment_status` de la session (point 5), événements cochés dans le tableau de bord (point 22), droits d'une clé `rk_test_` suffisants pour `stripe listen` (sinon `sk_test_` pour la seule CLI).
31. **Audit court du lot 4 (2026-12-14)** (§ 12 ; § Risques) : aucune faille critique, haute ou moyenne. Corrigés, sur décision de l'utilisatrice :
   - **B1, pages légales exactes** : seuls `pi_…` (`payment_reference`) et `re_…` (référence de remboursement) sont conservés avec la commande, `cs_…` jamais ; `pi_…`, `evt_…` et `re_…` figurent dans les journaux avec l'UUID de commande, sans montant ; les montants n'apparaissent que dans les messages de webhook en attente ou en échec (file Messenger, purgés à 30 jours).
   - **B2, affichage des blocs Stripe** : les blocs Stripe des pages légales s'affichent si Stripe est actif **ou** si une commande `payment_gateway = stripe` existe (service `App\Legal\UsageDeStripe`, requête `LIMIT 1` mise en cache 300 s, variable globale Twig `usage_stripe` ; délai maximal de 5 min après le premier paiement Stripe) ; une bascule vers `fake` ne fait donc pas disparaître la mention tant que des données Stripe existent. Le bandeau de démo reste lié à la seule passerelle active (`passerelle_stripe`, point 29).
   - **B3, identifiants pseudonymes** : les identifiants Stripe sont présentés comme des données pseudonymes (Stripe peut les relier aux données saisies chez lui), et non comme anonymes.
   - **B4, conteneur `stripe-cli` durci** (point 26) : utilisateur `65534:65534`, `read_only`, tmpfs `/tmp` et `/home/stripe`, garde de la clé en motif `sk_test_?*|rk_test_?*` (préfixe seul refusé), vérifiée jusqu'à la réponse 401 d'une clé factice.
   - **Risque accepté rappelé** : la clé Stripe reste visible par `docker inspect` en dev, comme les autres secrets (ADR 0009).
