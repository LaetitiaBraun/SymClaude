# 0005 — Propriétés `readonly` des entités et hydratation Doctrine

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-02
- **Statut :** acceptée
- **Auteur :** agent `architecte`

## Contexte

L'amendement de l'ADR 0001 a retiré `readonly` des identifiants : avec les objets paresseux natifs (obligatoires sous PHP 8.5, doctrine/orm 3.8.0, DoctrineBundle 3.4.2), Doctrine réécrit un champ déjà initialisé avec une **nouvelle instance** d'objet, et `ReadonlyAccessor::setValue()` (`vendor/doctrine/orm/src/Mapping/PropertyAccessors/ReadonlyAccessor.php`, lignes 33-47) refuse tout changement détecté par `!==`.

Le même mécanisme reste actif pour `EntityManager::refresh()`, qui réhydrate tous les champs d'une entité déjà initialisée (`UnitOfWork::createEntity()` avec `HINT_REFRESH`). Propriétés encore `readonly` de type objet :

| Entité | Propriété | Type |
|--------|-----------|------|
| `User` | `createdAt` | `\DateTimeImmutable` |
| `Product` | `createdAt` | `\DateTimeImmutable` |
| `Order` | `createdAt` | `\DateTimeImmutable` |
| `Order` | `user` | `User` (ManyToOne) |
| `OrderItem` | `order` | `Order` (ManyToOne) |
| `OrderItem` | `product` | `?Product` (ManyToOne, `onDelete: SET NULL`) |
| `ResetPasswordRequest` | `user` | `User` (ManyToOne, propriété promue) |

Faits vérifiés le 2026-12-02 :

- **Dates** : un `refresh()` sur un `User` ou un `Product` de la base de démo lève `LogicException: Attempting to change readonly property App\Entity\User::$createdAt` (resp. `Product::$createdAt`) — script de lecture seule avec un EntityManager autonome. Le type `datetime_immutable` crée toujours une nouvelle instance : l'échec est **systématique**.
- **Associations** : à l'état normal, `createEntity()` reprend l'instance de la carte d'identité, identique à la valeur actuelle : pas d'exception. Elles échouent en revanche dans deux cas réels : la clé étrangère est passée à `NULL` en base (`OrderItem.product` après suppression du produit, `SET NULL` voulu par l'ADR 0003) et l'entité liée a été détachée puis rechargée (autre instance).
- **Scalaires** (`OrderItem::productName`, `productImage`, `unitPriceInCents`, `quantity`) : comparés par valeur, ils ne lèvent une exception que si la base a été modifiée hors de l'application, ce qui est précisément ce qu'une archive doit refuser.
- **Usages actuels** : aucun appel à `refresh()`, `_refresh()` ni `refresh_all()` dans `src/` et `tests/`. Les factories étendent `PersistentObjectFactory` (pas de proxy Foundry, donc pas d'auto-refresh de proxy). L'auto-refresh par objets paresseux de Foundry 2.17.1 n'est **pas activé** : `zenstruck_foundry.enable_auto_refresh_with_lazy_objects` est absent de `config/packages/zenstruck_foundry.yaml`, donc vaut `false` (avec une dépréciation). Foundry annonce que cette option sera **forcée à `true` en 3.0** ; `PersistenceManager::autorefresh()` appelle alors `$om->refresh()` sur chaque objet suivi.
- `Zenstruck\Foundry\Persistence\refresh()` **avale** les `LogicException` levées par Doctrine (`PersistenceManager.php`, lignes 305-312) : dans un test, l'objet n'est alors silencieusement pas rafraîchi, et les assertions portent sur des valeurs périmées.

## Décision

Option (a) : **retirer `readonly` de toutes les propriétés de type objet des entités** (dates et associations), en gardant l'immuabilité par encapsulation : écriture dans le constructeur uniquement, **aucun setter**.

- Concerné : les sept propriétés du tableau ci-dessus.
- **Conservé** : `readonly` sur les propriétés **scalaires** immuables, en particulier les quatre colonnes snapshot de `OrderItem`. C'est là que porte l'intention de l'ADR 0003 (le prix, le nom, l'image et la quantité d'une ligne ne changent jamais) et `readonly` n'y présente aucun risque.
- Règle générale pour toute future entité : `readonly` est **interdit** sur une propriété mappée par Doctrine dont le type est un objet (identifiant, date, enum adossée à un objet, association, embeddable) ; il est permis sur une propriété scalaire (`int`, `string`, `bool`, éventuellement nullable) jamais modifiée après le constructeur.
- Un test d'architecture fait respecter la règle (voir « Travail à réaliser »).

Aucun changement de schéma : **pas de migration**.

## Conséquences

- `refresh()` fonctionne sur toutes les entités, y compris l'auto-refresh de Foundry 3 ; `OrderItem` peut être rafraîchie après la suppression de son produit (`product` passe à `null`, le snapshot reste intact).
- Les dates de création et les liens « propriétaires » (`Order.user`, `OrderItem.order`, `OrderItem.product`, `ResetPasswordRequest.user`) ne sont plus protégés par le moteur PHP contre une réécriture interne à la classe. Le garde-fou devient : pas de setter, revue de code, test d'architecture. `\DateTimeImmutable` étant lui-même immuable, seule une réaffectation serait possible, et elle supposerait d'ajouter du code dans l'entité.
- L'ADR 0003 est amendé en conséquence (point 2).
- Le test d'architecture empêche de réintroduire le problème sur une nouvelle entité (`Address`, `Payment`, etc.).

## Travail à réaliser (agent `dev-symfony`)

1. **Entités** — retirer `readonly`, ne rien ajouter d'autre (aucun setter, aucune modification de mapping) :
   - `src/Entity/User.php` : `private \DateTimeImmutable $createdAt;`
   - `src/Entity/Product.php` : `private \DateTimeImmutable $createdAt;`
   - `src/Entity/Order.php` : `private User $user;` et `private \DateTimeImmutable $createdAt;`
   - `src/Entity/OrderItem.php` : `private Order $order;` et `private ?Product $product;` (garder `readonly` sur `productName`, `productImage`, `unitPriceInCents`, `quantity`)
   - `src/Entity/ResetPasswordRequest.php` : paramètre promu `private User $user`
   - Sur chaque propriété modifiée, un commentaire court du même style que celui de `$id` : « Immuable par encapsulation (aucun setter). Pas de `readonly` : voir ADR 0005. »
2. **Test d'architecture** `tests/Unit/Entity/ProprietesReadonlyDesEntitesTest.php` : parcourir les classes de `src/Entity/` portant `#[ORM\Entity]` ; pour chaque propriété `readonly` (`ReflectionProperty::isReadOnly()`), échouer si son type n'est pas un type intégré scalaire (`ReflectionNamedType::isBuiltin()` et nom parmi `int`, `string`, `bool`), en nommant la classe et la propriété dans le message. Vérifier aussi que `OrderItem::$productName`, `$productImage`, `$unitPriceInCents` et `$quantity` **restent** `readonly` (protection de l'ADR 0003).
3. **Test d'intégration** `tests/Integration/RafraichissementDesEntitesTest.php` (`KernelTestCase`, `Factories`, `ResetDatabase`, sur le modèle de `ChargementDiffereDesAssociationsTest`) :
   - pour chacune des six entités : persister, `flush()`, `refresh()` sans exception, valeurs inchangées (`createdAt` égal à la seconde près, mêmes entités liées) ;
   - `OrderItem` dont le produit est supprimé (`remove()` + `flush()`, donc `SET NULL` en base) : `refresh()` sans exception, `getProduct()` renvoie `null`, `getProductName()`, `getProductImage()`, `getUnitPriceInCents()`, `getQuantity()` inchangés.
4. Ne **pas** activer l'auto-refresh de Foundry dans cette tâche (voir « Point laissé ouvert »).

## Point laissé ouvert

`zenstruck_foundry.enable_auto_refresh_with_lazy_objects` : choisir explicitement `false` (comportement actuel, supprime la dépréciation) ou `true` (comportement de Foundry 3, possible une fois cet ADR appliqué). Décision à prendre lors d'une évolution de la configuration des tests, hors de cette correction.

## Alternatives écartées

- **(b) Garder `readonly` et interdire `refresh()`** (règle documentée ou test qui échoue si `refresh()` est appelé) : la règle ne couvre pas les appels faits par une bibliothèque. Foundry 3 rendra l'auto-refresh obligatoire, et `Foundry\refresh()` masque déjà l'erreur au lieu de la signaler. Un test « détecteur de `refresh()` » par recherche textuelle serait fragile (appels indirects, Foundry). Enfin le cas `SET NULL` de `OrderItem.product` est une évolution **légitime** de la base que `readonly` empêche de refléter.
- **Retirer aussi `readonly` des scalaires de `OrderItem`** : aucun gain technique (comparaison par valeur, pas d'échec en usage normal) et perte de la garantie la plus utile de l'ADR 0003.
- **Revenir aux anciens proxys Doctrine** (sans objets paresseux natifs) : impossible avec PHP 8.5 et DoctrineBundle 3.4.2.
- **Configurer Doctrine pour ne pas utiliser `ReadonlyAccessor`** : pas d'option publique ; contourner un accesseur interne serait fragile à chaque mise à jour de l'ORM.
- **`readonly class`** : même problème, étendu à toutes les propriétés, et déjà écarté par l'ADR 0003.
