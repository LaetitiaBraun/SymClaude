# 0001 — Identifiants UUIDv7 générés dans le constructeur

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-02
- **Statut :** acceptée
- **Auteur :** agent `architecte`

## Contexte

`CLAUDE.md` §4.1 impose des UUIDv7 (`Symfony\Component\Uid\UuidV7`, type Doctrine `uuid`) pour `Product`, `Order` et `User`. Le choix reste libre pour `Category` (ajoutée le 2026-12-02 à la demande de l'utilisatrice) et `OrderItem`.

Faits vérifiés dans le dépôt :

- `symfony/uid` v7.4.21 et le type Doctrine `uuid` du Doctrine Bridge sont disponibles.
- Sur MariaDB (DBAL 4.6), `PlatformHelper::hasNativeGuidType()` renvoie `false` : le type `uuid` est stocké en `BINARY(16)`.
- EasyAdmin crée les entités avec `new $entityFqcn()` (`AbstractCrudController::createEntity()`).

## Décision

1. **Toutes les entités** (`User`, `Category`, `Product`, `Order`, `OrderItem`) ont un identifiant UUIDv7, type Doctrine `uuid`, colonne `BINARY(16)`.
2. L'identifiant est **créé dans le constructeur** (`$this->id = new UuidV7();`) et la propriété est `private readonly Uuid $id`. Pas de `#[ORM\GeneratedValue]` ni de `CustomIdGenerator`.

## Conséquences

- Un seul type d'identifiant dans tout le schéma : factories Foundry, back-office, routes (`{id}` avec `Requirement::UUID_V7`) et tests suivent la même règle.
- L'identifiant existe **avant** le `persist()` : `Order::addItem()` peut construire des `OrderItem` complets et `readonly`, et un identifiant peut être placé en session ou dans un événement avant le `flush()`.
- `OrderItem` en a le plus besoin : avec un auto-incrément, l'identifiant vaudrait `null` jusqu'au `flush()` et ne pourrait pas être `readonly`, ce qui affaiblirait l'immuabilité du snapshot (ADR 0003).
- Coût : 16 octets par clé et par clé étrangère au lieu de 4 ; négligeable pour les volumes d'un sandbox. Les UUIDv7 étant ordonnés dans le temps, les insertions restent séquentielles dans l'index primaire.
- En SQL brut (phpMyAdmin), les identifiants s'affichent en binaire : utiliser `HEX(id)` ou passer par Doctrine.

## Alternatives écartées

- **Auto-incrément pour `Category` et `OrderItem`** : plus compact, mais deux stratégies d'identifiants à maintenir, identifiant indisponible avant le `flush()` et énumération triviale si un jour exposé dans une URL.
- **Génération par Doctrine (`CustomIdGenerator` avec `UuidGenerator`)** : identifiant nul avant le `persist()`, propriété non `readonly`.
- **Type `CHAR(36)`** : lisible en SQL, mais plus de deux fois plus volumineux et non retenu par le Doctrine Bridge sur cette plateforme.
