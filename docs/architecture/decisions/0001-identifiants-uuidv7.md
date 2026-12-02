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

## Amendement (2026-12-02)

**Le point 2 de la décision est modifié :** la propriété devient `private Uuid $id` (sans `readonly`), toujours **sans setter**. L'immuabilité de l'identifiant est désormais assurée par l'encapsulation : seul le constructeur l'écrit (`$this->id = new UuidV7();`), aucune méthode publique ne le modifie. Le reste de la décision (UUIDv7 pour toutes les entités, création dans le constructeur, type `uuid`, `BINARY(16)`) est inchangé. La règle s'applique aussi à `ResetPasswordRequest`, ajoutée depuis.

**Motif technique** (diagnostic de l'agent `debogueur`, 2026-12-02 ; PHP 8.5, doctrine/orm 3.8.0, DoctrineBundle 3.4.2) :

- Les objets paresseux natifs de PHP 8.4+ sont **obligatoires** avec cette combinaison (`vendor/doctrine/doctrine-bundle/src/DependencyInjection/Configuration.php`, lignes 371 et 415-419) : on ne peut pas revenir aux anciens proxys générés.
- `ProxyFactory::getProxy()` (`vendor/doctrine/orm/src/Proxy/ProxyFactory.php`, lignes 259-277) crée un fantôme (*lazy ghost*) dans lequel il écrit l'identifiant connu, une instance `Uuid` A.
- À l'initialisation du fantôme, `UnitOfWork::createEntity()` (`vendor/doctrine/orm/src/UnitOfWork.php`, lignes 2674-2677) réécrit tous les champs mappés, dont l'identifiant, converti depuis la base en une **nouvelle** instance `Uuid` B.
- `ReadonlyAccessor::setValue()` (`vendor/doctrine/orm/src/Mapping/PropertyAccessors/ReadonlyAccessor.php`, lignes 33-47) compare A et B par identité (`!==`) et lève `LogicException: Attempting to change readonly property ...::$id`.

**Conséquence constatée avant correction :** toute association chargée en différé et tout `EntityManager::getReference()` échouaient à l'initialisation (c'est ainsi que la réinitialisation du mot de passe plantait, `ResetPasswordRequest::getUser()`).

**Correction appliquée :** `private readonly Uuid $id` devient `private Uuid $id` dans les six entités `User`, `Category`, `Product`, `Order`, `OrderItem` et `ResetPasswordRequest`.

**Non-régression :** `tests/Integration/ChargementDiffereDesAssociationsTest.php` vide l'EntityManager puis traverse chaque association en différé (et un `getReference()`), ce qui force l'initialisation d'un fantôme.

**Conséquences de l'amendement :**

- PHP ne protège plus l'identifiant contre une réécriture *depuis l'intérieur de la classe* : ne jamais ajouter de `setId()` ni écrire `$this->id` hors du constructeur. La revue de code et l'absence de setter sont le garde-fou.
- La remarque des « Conséquences » ci-dessus sur `OrderItem` (« ne pourrait pas être `readonly` ») reste vraie pour le choix de l'UUID : l'identifiant existe toujours dès le constructeur, ce qui reste l'argument principal.
- Le même mécanisme touche `EntityManager::refresh()` sur les autres propriétés `readonly` de type objet : traité par l'ADR 0005.
