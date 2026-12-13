# 0006 — Passage de commande et workflow `order_process`

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-02
- **Statut :** acceptée (2026-12-02) — partie technique (§ 1 à 6) retenue par `architecte` ; choix du § 7 tranchés par l'utilisatrice le 2026-12-02 (toutes les recommandations retenues)
- **Auteur :** agent `architecte`
- **Liens :** ADR 0002 (marking store), 0003 (snapshot `OrderItem`), 0005 (`readonly`) ; `PLAN.md` étapes 9 et 10

## Contexte

L'étape 9 de `PLAN.md` met en place la `state_machine` `order_process` et la création d'une commande depuis le panier en session (`CartService`, `[uuid => quantité]`). Contraintes de `CLAUDE.md` : transitions uniquement par le workflow (jamais de `setStatus()`), montants en centimes `int`, snapshot `OrderItem`, contrôleurs maigres, et **décrément du stock + email de confirmation dans un abonné à `workflow.order_process.completed.pay`** (étape 10).

État constaté le 2026-12-02 : `config/packages/workflow.yaml` contient `workflows: null` ; `Order` expose `getMarking()` / `setMarking()` (ADR 0002) et `addItem()` (ADR 0003) ; `symfony/workflow`, `symfony/expression-language` et `symfony/ux-turbo` sont installés, `symfony/lock` ne l'est pas ; la session utilise le gestionnaire natif de PHP (fichiers, avec verrou de session) ; `EntityManager::wrapInTransaction()` (ORM 3.8) **ferme l'EntityManager** en cas d'exception.

## Décision

### 1. Graphe `order_process`

| Transition | De | Vers | Étape où elle est utilisée |
|------------|----|------|----------------------------|
| `checkout` | `cart` | `pending_payment` | 9 (validation du panier) |
| `pay` | `pending_payment` | `paid` | 10 (paiement factice « Succès ») |
| `cancel` | `pending_payment` | `cancelled` | 10 (« Abandon »), éventuellement expiration (§ 7) |
| `ship` | `paid` | `shipped` | 11 (back-office) ou « Plus tard » |
| `refund` | `paid`, `shipped` | `refunded` | 11 ou « Plus tard » — **sources à valider** (§ 7) |

Noms de transitions en anglais : `pay` est imposé par le nom d'événement de `CLAUDE.md` ; les autres suivent la même convention. Les noms sont centralisés dans `App\Workflow\OrderTransition` (classe `final` de constantes `string`, utilisables dans les attributs `#[AsGuardListener]` / `#[AsCompletedListener]`). Toutes les transitions sont configurées dès l'étape 9 : le graphe complet sert de spécification et `workflow:dump` le rend vérifiable.

Configuration (`config/packages/workflow.yaml`) :

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            audit_trail:
                enabled: '%kernel.debug%'
            marking_store:
                type: method
                property: marking
            supports:
                - App\Entity\Order
            initial_marking: !php/enum App\Enum\OrderStatus::Cart
            places: 'App\Enum\OrderStatus::*'
            transitions:
                checkout:
                    from: !php/enum App\Enum\OrderStatus::Cart
                    to: !php/enum App\Enum\OrderStatus::PendingPayment
                pay:
                    from: !php/enum App\Enum\OrderStatus::PendingPayment
                    to: !php/enum App\Enum\OrderStatus::Paid
                cancel:
                    from: !php/enum App\Enum\OrderStatus::PendingPayment
                    to: !php/enum App\Enum\OrderStatus::Cancelled
                ship:
                    from: !php/enum App\Enum\OrderStatus::Paid
                    to: !php/enum App\Enum\OrderStatus::Shipped
                refund:
                    from:
                        - !php/enum App\Enum\OrderStatus::Paid
                        - !php/enum App\Enum\OrderStatus::Shipped
                    to: !php/enum App\Enum\OrderStatus::Refunded
```

Si la normalisation des `!php/enum` dans `from` / `to` posait problème (`lint:yaml`, `workflow:dump`), remplacer par les valeurs chaînes (`cart`, `pending_payment`…) : le test de définition (§ Tests) garantit la cohérence avec l'enum.

Injection : `#[Target('order_process')] private readonly WorkflowInterface $orderProcess` (à confirmer par `debug:autowiring WorkflowInterface` ; sinon nom d'argument `$orderProcessStateMachine`).

**Gardes** :

- `checkout` est bloquée si la commande n'a aucune ligne (`#[AsGuardListener(workflow: 'order_process', transition: OrderTransition::CHECKOUT)]`, défense en profondeur : le service vérifie déjà le panier).
- **Pas de garde de sécurité dans le workflow** (`guard: "is_granted('ROLE_ADMIN')"`) : le contrôle d'accès se fait aux points d'entrée (voter, `access_control`, back-office). Une garde par expression bloquerait les fixtures et les commandes console (jeton absent, donc refus).

### 2. Passage du panier à la commande : `App\Service\CheckoutService`

`passerCommande(User $user, string $empreinte): Order`, dans cet ordre :

1. **Contrôles hors transaction** (l'EntityManager est fermé par `wrapInTransaction()` en cas d'exception : on ne lève donc rien de prévisible à l'intérieur) :
   - adresse confirmée si le choix § 7.2 le retient ;
   - panier non vide (`CartService::getLines()`, qui retire déjà les produits inactifs et ramène les quantités au stock) ;
   - **empreinte** : `CartService::getEmpreinte()` (SHA-256 des triplets `uuid:quantité:prixEnCentimes`, triés par uuid) doit être égale, par `hash_equals()`, à celle affichée sur la page récapitulative et renvoyée par le formulaire. Elle garantit que la cliente valide **exactement** ce qu'elle a vu : un prix modifié, un produit retiré ou un stock baissé entre-temps (le plafonnement de `getLines()` change l'empreinte) refusent la commande avec un message ;
   - total ≤ 2 147 483 647 centimes (plafond de la colonne `INT`).
   Échec : `App\Exception\CommandeException` (`\DomainException`, message affichable), panier conservé.
2. **Transaction** (`EntityManagerInterface::wrapInTransaction()`) : `new Order($user)` (état `cart`), `addItem($product, $quantity)` pour chaque ligne (snapshot et total en `int` par l'entité), `persist()`, `$orderProcess->apply($order, OrderTransition::CHECKOUT)`, puis `flush()` et `commit()` par `wrapInTransaction()`. L'état `cart` n'est jamais écrit en base (ADR 0002).
3. **Après la validation de la transaction seulement** : `CartService::clear()`. Un échec laisse le panier intact.

Le checkout **ne modifie pas le stock** (décrément au `pay`, `CLAUDE.md` §4.3), sauf si l'option B ou C du § 7.1 est retenue.

### 3. Concurrence et double soumission

**Dernier exemplaire commandé par deux clients (option A du § 7.1, recommandée).** Le checkout n'écrit rien sur `product` : poser un verrou y serait inutile. Les deux commandes passent en `pending_payment` ; **l'invariant « jamais de stock négatif ni de survente » est garanti au `pay`** (étape 10) par une requête atomique conditionnelle dans la transaction du paiement :

```sql
UPDATE product SET stock = stock - :q WHERE id = :id AND stock >= :q
```

Zéro ligne modifiée : exception, annulation de la transaction, la seconde cliente est prévenue (« ce piano vient d'être vendu ») et sa commande passe en `cancelled` (transaction séparée).

**Transitions concurrentes sur une même commande** (étape 10 et suivantes : double clic sur « Simuler succès », `pay` et `cancel` dans deux onglets) : **verrou pessimiste sur la ligne `customer_order`**. Un service unique (étape 10, par ex. `App\Workflow\OrderTransitioner::appliquer(Order, string $transition)`) fait, dans `wrapInTransaction()` : `refresh($order, LockMode::PESSIMISTIC_WRITE)`, `can()`, `apply()`. La seconde requête attend la première, relit l'état `paid` et `can('pay')` renvoie `false` : **aucun événement `completed.pay` n'est émis deux fois**, donc ni double décrément ni double email.

**Double soumission du checkout** (double clic sur « Valider ») :

- Turbo désactive le bouton pendant l'envoi ;
- le verrou de session natif de PHP sérialise les deux requêtes : la seconde lit un panier déjà vidé, le contrôleur la redirige vers l'historique avec un message (« Votre commande a déjà été enregistrée ») ;
- risque résiduel documenté : avec un gestionnaire de session sans verrou (Redis, préproduction), une seconde commande `pending_payment` peut apparaître. Sans réservation de stock (option A) elle est sans conséquence (annulable, expirable). À revoir à l'étape 13 si le gestionnaire de session change (verrou `symfony/lock` par utilisateur).

### 4. Parcours, routes et contrôle d'accès

| Méthode | Chemin | Nom | Contrôleur | Accès |
|---------|--------|-----|------------|-------|
| GET | `/commande` | `app_commande` | `CheckoutController::recapitulatif` | `ROLE_USER` (`access_control ^/commande`) ; panier vide : redirection `/panier` |
| POST | `/commande/valider` | `app_commande_valider` | `CheckoutController::valider` | `ROLE_USER`, CSRF `commande_valider` (jeton avec état), DTO `ValidationCommandeData` (`#[MapRequestPayload]`, champ `empreinte`) ; succès : redirection **303** |
| GET | `/compte/commandes` | `app_compte_commandes` | `AccountOrderController::liste` | `ROLE_USER` (`^/compte`), commandes de l'utilisatrice, `id` décroissant, paginées |
| GET | `/compte/commandes/{id}` | `app_compte_commande` | `AccountOrderController::detail` | `#[MapEntity]` + `#[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: 404)]` |

- **Voter** `App\Security\Voter\OrderVoter`, attribut `ORDER_VIEW` : accordé seulement si `order.user.id` égale l'identifiant de l'utilisatrice connectée (comparaison `Uuid::equals()`). Refus traduit en **404** (ne révèle pas l'existence de la commande). L'administration consulte les commandes dans le back-office (étape 11), pas par ces pages. L'étape 10 ajoutera `ORDER_PAY` (propriétaire et `workflow_can(order, 'pay')`).
- **Historique** : `OrderRepository::findForUserPaginated()` ; l'index de clé étrangère `user_id` contient implicitement la clé primaire (InnoDB) : le tri par `id` (UUIDv7, chronologique) n'exige **aucun nouvel index**. « Mon compte » affiche les 5 dernières commandes et un lien vers la liste complète.
- **Point d'accroche du paiement (étape 10)** : à l'étape 9, `valider` redirige vers `app_compte_commande` ; la page détail affiche, si `workflow_can(order, 'pay')`, un bloc « Paiement » (« Le paiement en ligne sera disponible prochainement »). L'étape 10 remplace la cible de redirection par l'URL fournie par `PaymentGatewayInterface` et le bloc par un lien vers la page de paiement factice : une ligne de contrôleur et un bloc de template, aucun changement de service.
- Affichage du statut : `OrderStatus::label(): string` (français ; remplacé par la traduction plus tard). Les lignes s'affichent **uniquement** à partir des colonnes snapshot.

### 5. Événements

- Étape 9 : aucun abonné métier ; garde de `checkout` (§ 1) ; `audit_trail` en dev.
- Étape 10 (pour mémoire) : abonné à `workflow.order_process.completed.pay` (`#[AsCompletedListener(workflow: 'order_process', transition: OrderTransition::PAY)]`) qui, **dans la transaction de `OrderTransitioner`**, décrémente le stock par la requête atomique ci-dessus, puis envoie l'email. L'email doit partir **en dernier** (priorité plus basse) et un échec d'envoi ne doit pas annuler le paiement (journaliser l'erreur ; en dev le transport Messenger des emails est `sync`).

### 6. Schéma

**Aucune modification de schéma ni migration** avec l'option A du § 7.1. Pas de colonne `version` (voir alternatives).

### 7. Choix de l'utilisatrice (tranchés le 2026-12-02)

**Choix retenus** (toutes les recommandations) :

1. Stock : **option A**, aucune réservation, décrément atomique au `pay` (étape 10).
2. Adresse email non confirmée : **A**, elle bloque la validation de la commande.
3. Expiration des commandes `pending_payment` : **B**, reportée à « Plus tard » (commande `app:commandes:expirer` appliquant `cancel`).

   > **Renvoi (2026-12-13) :** l'expiration est reprise par l'[ADR 0012](0012-expedition-simulee-et-remboursement.md) (§ 6, acceptée le 2026-12-13) : `app:commandes:expirer`, délai de 24 heures, motif d'annulation `expiration` et email à la cliente, à l'étape 16 de `PLAN.md`.

4. Commandes de démo : **A**, dès l'étape 9, créées par le workflow (client1 : `pending_payment`, `paid`, `shipped`, `cancelled` ; client2 : aucune).
5. Graphe : `refund` depuis `paid` **et** `shipped` ; pas d'annulation par la cliente à l'étape 9.
6. Images : **A**, `delete_on_update` et `delete_on_remove` à `false` dans `vich_uploader.yaml`.
7. Référence affichée : **UUID complet**, aucune colonne.

Options présentées (pour mémoire) :

1. **Moment de réservation du stock.**
   - **A (recommandée)** — aucune réservation : contrôle au checkout, décrément atomique au `pay`. Respecte `CLAUDE.md` à la lettre, aucune migration ; une cliente peut voir sa commande refusée au paiement si quelqu'un a payé avant elle.
   - B — décrément au checkout, remise en stock à `cancel` (et à l'expiration) : plus de survente promise, mais contredit `CLAUDE.md` §4.3 (à amender) et impose l'expiration.
   - C — réservation « douce » : disponible = stock − quantités des commandes `pending_payment` non expirées, calculé sous verrou `PESSIMISTIC_WRITE` des lignes `product` (triées par id, contre les interblocages) ; décrément toujours au `pay`. Impose l'expiration et un index (`status`, `created_at`).
2. **Adresse email non confirmée.** **A (recommandée)** — bloque la validation (cohérent avec le texte déjà affiché dans « Mon compte » et le commentaire de `User::$isVerified`) ; le récapitulatif reste visible avec un lien de renvoi. B — n'est pas bloquante.
3. **Expiration des commandes `pending_payment`.** A — rien ; **B (recommandée avec l'option 7.1 A)** — « Plus tard » (commande console `app:commandes:expirer` appliquant `cancel`) ; C — commande console dès l'étape 10. Obligatoire si 7.1 B ou C.
4. **Commandes de démo.** **A (recommandée)** — oui, créées par le workflow dans la story (client1 : `pending_payment`, `paid`, `shipped`, `cancelled` ; client2 : aucune, pour l'historique vide). B — non. C — seulement après l'étape 10 (pour que `pay` décrémente le stock et envoie l'email de façon réaliste).
5. **Graphe** : `refund` aussi depuis `shipped` (recommandé) ou seulement depuis `paid` ; annulation par la cliente d'une commande `pending_payment` depuis sa page détail dès l'étape 9 (recommandé : non, c'est le bouton « Abandon » de l'étape 10).
6. **Images des commandes passées** (point ouvert de `MEMORY.md`, à trancher maintenant que la page détail affiche `productImage`). **A (recommandée)** — `delete_on_update` et `delete_on_remove` à `false` dans `vich_uploader.yaml` (fichiers orphelins acceptés dans un sandbox) ; B — garder la suppression et afficher l'image de remplacement si le fichier manque ; C — copier le fichier dans `public/uploads/orders/` au checkout (vrai snapshot, plus de code).
7. **Référence affichée** : UUID complet (recommandé, aucune colonne) ou numéro lisible (`MC-2026-000123`, colonne et migration).

## Conséquences

- Le statut ne change que par `WorkflowInterface::apply()` ; une commande validée est figée (lignes, total, prix vus par la cliente grâce à l'empreinte).
- Aucune survente possible : la seule écriture du stock est la requête atomique conditionnelle de l'étape 10.
- Les abonnés de `completed.pay` s'exécutent dans la transaction du paiement : un décrément impossible annule tout le paiement.
- Les pages commande ne révèlent jamais l'existence d'une commande d'autrui (404).
- Un test d'architecture interdit `->setMarking(` dans `src/` et toute méthode `setStatus` sur `Order` (conséquence prévue par l'ADR 0002).

## Alternatives écartées

- **Verrou optimiste `#[ORM\Version]` sur `Product`** : toute modification du back-office (description, image Vich qui touche `updatedAt`) ferait échouer les paiements concurrents et inversement ; impose une logique de nouvelle tentative et une migration, pour un problème que la requête atomique règle en une instruction.
- **Verrou optimiste sur `Order`** : la vérification n'a lieu qu'au `flush()`, **après** l'exécution des abonnés de `completed.pay` ; l'email du second paiement (transport `sync` en dev) serait déjà parti avant l'annulation. Le verrou pessimiste empêche l'événement lui-même.
- **Verrou pessimiste sur `product` au checkout avec l'option A** : le checkout n'écrit pas le stock, le verrou ne protégerait rien.
- **Décrément par `setStock()` en mémoire** au `pay` : lecture puis écriture non atomiques, survente possible.
- **Jeton d'idempotence en base** (colonne unique sur `customer_order`) contre le double clic : robuste mais schéma et code en plus, alors que verrou de session + Turbo + panier vidé suffisent et qu'un doublon est sans conséquence sans réservation.
- **Garde de sécurité dans le workflow** (`is_granted`) : voir § 1.
- **Logique dans `CartLiveComponent`** : le composant reste dédié au panier ; la validation est un formulaire POST classique (CSRF, redirection 303), sans `fetch()`.
