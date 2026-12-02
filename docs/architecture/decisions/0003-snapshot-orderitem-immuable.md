# 0003 — `OrderItem`, snapshot immuable

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-02
- **Statut :** acceptée
- **Auteur :** agent `architecte`

## Contexte

`CLAUDE.md` §4.1 : `OrderItem` est une archive immuable qui copie `productName`, `productImage` et `unitPriceInCents` au moment de l'achat. Le produit peut ensuite changer de prix, d'image ou être retiré. Il faut décider comment garantir l'immuabilité côté PHP, ce qu'on fait du lien vers `Product` et où vivent les totaux.

## Décision

1. **Création unique** par `Order::addItem(Product $product, int $quantity): OrderItem`, qui appelle `new OrderItem($this, $product, $quantity)`. Le constructeur lit lui-même le nom, l'image et le prix du produit : les valeurs copiées sont toujours cohérentes entre elles.
2. **Immuabilité PHP** : `final class OrderItem`, toutes les propriétés `private readonly` (identifiant compris, ADR 0001), **aucun setter**, uniquement des getters. Pas de `readonly class` (sans gain ici et moins tolérant avec les proxys Doctrine).
3. **Garde-fous** : le constructeur refuse une quantité inférieure à 1 et un prix négatif (`\InvalidArgumentException`) ; `addItem()` refuse si la commande n'est plus à l'état `cart` (`\LogicException`) et si le produit figure déjà dans la commande.
4. **Lien vers `Product` conservé** mais **nullable**, `onDelete: SET NULL`. Il sert à la navigation (fiche produit) et aux statistiques, jamais à l'affichage de la ligne, qui n'utilise que les colonnes snapshot.
5. **Totaux** : le total de ligne n'est pas stocké (`getLineTotalInCents()` = prix unitaire × quantité, deux valeurs immuables) ; le total de la commande (`Order.totalInCents`) est stocké, recalculé seulement par `addItem()`, donc figé avec les lignes. Il sert aux listes (back-office, compte client) sans charger les lignes.

## Conséquences

- Une modification ultérieure du produit (prix, nom, image) ne change aucune commande passée.
- Doctrine hydrate les propriétés `readonly` par réflexion (pris en charge par l'ORM 3.x) ; seul le constructeur les écrit côté application.
- **Image** : seul le nom de fichier est copié. Avec la configuration Vich actuelle (`delete_on_update: true`, `delete_on_remove: true`), remplacer l'image d'un produit supprime le fichier : la ligne garde un nom de fichier mort. À trancher à l'étape 9 ou 11 (désactiver ces options ou image de remplacement à l'affichage).
- Pas de recalcul possible d'une commande passée : c'est voulu.

## Alternatives écartées

- **Setters protégés par un drapeau « verrouillé »** : immuabilité seulement par convention, plus de code.
- **Constructeur recevant les valeurs déjà extraites** (`name`, `image`, `price`) : plus souple pour les tests, mais permet de construire une ligne incohérente avec son produit. Les tests passent par un `Product` construit en mémoire.
- **Sans lien vers `Product`** : archive plus pure, mais on perd la navigation et les statistiques par produit sans bénéfice réel puisque l'affichage n'en dépend pas.
- **Lien non nullable avec `RESTRICT`** : interdirait toute suppression de produit vendu ; on préfère le retrait logique (`active = false`, ADR 0004) avec `SET NULL` en filet de sécurité.
- **Total de ligne stocké** : dénormalisation sans utilité, la multiplication est triviale.

## Amendement (2026-12-02)

**Le point 2 de la décision est modifié.** Seules les propriétés **scalaires** de `OrderItem` restent `private readonly` : `productName`, `productImage`, `unitPriceInCents` et `quantity`, c'est-à-dire tout le contenu du snapshot. L'identifiant (`$id`, amendement de l'ADR 0001) et les associations `order` et `product` perdent `readonly` et restent immuables par **encapsulation** : écrits uniquement dans le constructeur, aucun setter.

Motif : avec les objets paresseux natifs de Doctrine (obligatoires sous PHP 8.5), une propriété `readonly` de type objet casse le chargement en différé (identifiant) ou `EntityManager::refresh()` (associations, notamment `product` passé à `NULL` par `onDelete: SET NULL`). Détail et règle générale : ADR 0005.

La conséquence « Doctrine hydrate les propriétés `readonly` par réflexion » reste vraie pour les scalaires du snapshot. Un test d'architecture (ADR 0005) vérifie que ces quatre propriétés restent `readonly`.
