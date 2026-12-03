# Étape 4 : modèle de données

- **Date** : 2026-12-02 10:43
- **Branche** : feature/04-architecture

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; questions à l'utilisatrice (catégories, compte, adresse, champs produit) ; contrôle de l'embeddable Vich ; relecture d'`Order` et d'`OrderItem` ; correction de `database-schema.md` ; mise à jour de `PLAN.md` et de la mémoire ; rédaction de la fiche |
| architecte | opus | Conception du schéma, 4 ADR, vérifications dans le vendor (marking store et BackedEnum, type `uuid`, Vich 3), plan d'implémentation : OK |
| dev-symfony | sonnet | Enum, 5 entités, 4 repositories, ajout de `symfony/clock` : OK (mapping valide) |
| migrations | sonnet | Migration `Version20261202093723` générée, relue contre le schéma, appliquée, réversibilité testée : OK, aucun écart |
| testeur | sonnet | 20 tests unitaires des entités (38 assertions) : OK, aucun bug |
| verificateur | haiku | PHPUnit, lints, `schema:validate`, `migrations:status`, `composer validate`, contrôles statiques : verdict **OK** |
| redacteur-docs | haiku | Mise à jour de `docs/architecture/overview.md` : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `src/Enum/OrderStatus.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Category.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/CategoryRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `migrations/Version20261202093723.php` — créé
- `tests/Unit/Entity/OrderTest.php` — créé
- `tests/Unit/Entity/OrderItemTest.php` — créé
- `tests/Unit/Entity/ProductTest.php` — créé
- `tests/Unit/Entity/UserTest.php` — créé
- `tests/Unit/Entity/CategoryTest.php` — créé
- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-identifiants-uuidv7.md` — créé
- `docs/architecture/decisions/0002-persistance-etat-workflow-order-process.md` — créé
- `docs/architecture/decisions/0003-snapshot-orderitem-immuable.md` — créé
- `docs/architecture/decisions/0004-categories-et-retrait-des-produits.md` — créé
- `docs/architecture/overview.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_10-43_Etape-4-modele-de-donnees.md` — créé

## Résumé des changements

- **Décisions de l'utilisatrice :**
  - classement par une entité `Category` ;
  - compte obligatoire pour commander ;
  - adresse de livraison reportée ;
  - pas de caractéristiques supplémentaires sur `Product`.
- **Conception (`architecte`, ADR 0001 à 0004) :**
  - UUIDv7 pour toutes les entités, créés dans le constructeur (`readonly`, `BINARY(16)`) ;
  - statut de commande en colonne `VARCHAR(32)` mappée sur l'enum `OrderStatus`, accédée par le `MethodMarkingStore` natif (`getMarking`/`setMarking` `@internal`), sans aucun `setStatus()` ;
  - `Order` créée à la validation du panier, à l'état `cart` ;
  - `OrderItem` en `final` et `readonly`, créé seulement par `Order::addItem()`, avec un lien produit en `SET NULL` ;
  - `Category` à nom unique, `Product.category` obligatoire en `RESTRICT` ;
  - retrait d'un produit par `active = false`.
- **Implémentation :** tables `app_user`, `category`, `product`, `customer_order`, `order_item` (plus `messenger_messages`, issue de la recette webapp). Montants en `INT` (centimes), `image_filename` en `VARCHAR(255)`, index et unicités nommés, `ON DELETE` conformes au schéma.
- **Tests :** état initial, total, refus d'ajout hors de l'état `cart` et refus d'un doublon, `OrderItem` qui ne bouge plus après modification du produit, validations du constructeur, valeurs par défaut de `Product`, `updatedAt` avec Vich, normalisation de l'email, `ROLE_USER`, UUIDv7.
- **Corrections de la session principale dans `database-schema.md` :** le document est maintenant présenté comme implémenté (il disait encore « spécification ») et `symfony/clock` comme déclaré explicitement.

## Raison

Étape 4 de `PLAN.md` : poser le modèle de données conforme à `CLAUDE.md` §4.1, socle des étapes 5 à 11 (fixtures, catalogue, authentification, panier, workflow, paiement, back-office).

## Vérification

`verificateur` : **OK**.
- PHPUnit : 20 tests, 38 assertions.
- Lints container, Twig et YAML (32 fichiers) : OK.
- `doctrine:schema:validate` : mapping et synchronisation OK.
- `migrations:status` : 1 migration exécutée, aucune en attente.
- `composer validate` : OK.
- Contrôles statiques : `strict_types` présent partout, aucun `float` ni `DECIMAL`, aucun `setStatus` ni `setTotalInCents`, aucun appel à `setMarking()` dans `src/`.

## Mémoire

`.claude/MEMORY.md` :
- « Décisions » : lignes de l'architecte et choix de l'utilisatrice ;
- « Point de reprise » et « À faire » mis à jour ;
- « Points ouverts » : liste des catégories, images des commandes passées avec Vich, taille maximale des images à faire valider.

## Message de commit proposé

```
feat: modèle de données (entités, enum OrderStatus, migration initiale, tests unitaires, ADR 0001-0004)
```
