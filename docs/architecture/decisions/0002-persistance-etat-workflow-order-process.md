# 0002 — Persistance de l'état du workflow `order_process`

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-02
- **Statut :** acceptée (configuration du workflow à l'étape 9)
- **Auteur :** agent `architecte`

## Contexte

`CLAUDE.md` §4.3 impose une `state_machine` nommée `order_process`, une `BackedEnum` `App\Enum\OrderStatus` (`cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`) et interdit de changer le statut par un `$order->setStatus(...)` manuel. Il faut choisir comment l'état est stocké sur `Order` et comment le marking store y accède.

Constats faits dans le code installé (`symfony/workflow` v7.4.24, `symfony/framework-bundle` v7.4.24) :

- `MethodMarkingStore::getMarking()` : si le getter renvoie une `\BackedEnum`, il utilise `->value` comme nom de place (mode `singleState`).
- `MethodMarkingStore::getSetter()` : si le premier paramètre de la méthode `set<Property>()` est typé par une `BackedEnum`, le store appelle `$type::from($marking)` et passe l'**enum** (et non une chaîne). Même chose pour une propriété publique typée. Le `CHANGELOG.md` du composant l'annonce : « Add support for `BackedEnum` in `MethodMarkingStore` ».
- Le store exige une méthode **publique** `get<Property>()` / `set<Property>()` ou une propriété **publique**. Une propriété à visibilité asymétrique (`public private(set)`) ne convient pas : l'écriture se fait depuis une closure statique extérieure à la classe et échouerait.
- La configuration accepte les enums : `places: 'App\Enum\OrderStatus::*'` (motif `FQCN::glob`, normalisé en `->value`), ainsi que des `BackedEnum` dans `initial_marking` et dans `from` / `to` des transitions.
- La propriété par défaut du store est `marking`.

## Décision

1. **Colonne** `customer_order.status`, `VARCHAR(32)` non nul, mappée `#[ORM\Column(length: 32, enumType: OrderStatus::class)]` sur `private OrderStatus $status`, avec un index.
2. **Accès du workflow** par le `MethodMarkingStore` natif, propriété `marking` (valeur par défaut) : `Order` expose
   - `getMarking(): OrderStatus` et
   - `setMarking(OrderStatus $marking, array $context = []): void`, documentée `@internal` (« réservée au marking store du workflow `order_process` »), qui met aussi à jour `updatedAt`.
3. **Lecture applicative** par `getStatus(): OrderStatus` (templates, back-office, repositories). Il n'existe **aucune** méthode `setStatus()`.
4. **État initial** : le constructeur de `Order` fixe `OrderStatus::Cart`, ce qui correspond à l'`initial_marking: cart` qui sera configuré à l'étape 9.
5. **État `cart` et panier en session** : le panier vit en session (`CartService`, `[productUuid => quantity]`) tant que l'utilisatrice n'a pas validé sa commande. Aucune `Order` n'est créée pendant la navigation. À la validation (étape 9), dans **une seule transaction** : création de l'`Order` (état `cart`), ajout des lignes snapshot par `addItem()`, application de la transition vers `pending_payment`, `flush()`. L'état `cart` désigne donc une commande en cours de constitution, modifiable par `addItem()` seulement dans cet état ; en fonctionnement normal il n'est jamais persisté. Le nom de la transition et le moment exact restent à confirmer à l'étape 9.
6. **Configuration prévue à l'étape 9** (à ne pas écrire maintenant) :

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            marking_store: { type: method, property: marking }
            supports: [App\Entity\Order]
            initial_marking: !php/enum App\Enum\OrderStatus::Cart
            places: 'App\Enum\OrderStatus::*'
            # transitions : définies à l'étape 9
```

## Conséquences

- Aucun code d'infrastructure à écrire : le store natif convertit la chaîne en enum et inversement.
- Le nom `setStatus()` n'existe pas, ce qui supprime le piège visé par `CLAUDE.md`. `setMarking()` reste techniquement publique (contrainte du store) : une convention `@internal` et un test d'architecture (étape 9 : aucun appel à `->setMarking(` dans `src/` hors workflow) la protègent.
- `VARCHAR` plutôt qu'un `ENUM` SQL natif : ajouter un état ne demande pas de modifier le type de colonne ; la validité des valeurs est garantie par l'enum PHP (Doctrine lève une erreur à l'hydratation d'une valeur inconnue).
- Le contenu d'une commande (lignes, total) est figé dès qu'elle quitte `cart`.

## Alternatives écartées

- **Marking store personnalisé** (service écrivant la propriété privée par réflexion ou closure liée) : aucune méthode publique d'écriture, mais du code d'infrastructure à maintenir et à tester pour un gain faible ; le store natif gère déjà les enums.
- **Propriété `status` avec `setStatus(OrderStatus, array)`** : fonctionne, mais crée précisément la méthode que `CLAUDE.md` interdit d'appeler.
- **Propriété publique ou `public private(set)`** : la première expose l'écriture à tout le code, la seconde est incompatible avec l'écriture depuis le store.
- **Getter / setter en `string`** : conversion manuelle inutile depuis la 7.4 et perte du typage.
- **Créer l'`Order` dès le premier ajout au panier** (panier en base, état `cart` persistant) : contredit `CLAUDE.md` §4.2 (panier en session) et laisserait des commandes abandonnées en base.
