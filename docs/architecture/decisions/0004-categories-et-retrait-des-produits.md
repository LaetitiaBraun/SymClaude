# 0004 — Catégories et retrait des produits

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-02
- **Statut :** acceptée (liste des catégories à définir)
- **Auteur :** agent `architecte`

## Contexte

Le 2026-12-02, l'utilisatrice a décidé de classer les pianos par une entité `Category` gérée dans le back-office (`Product` ManyToOne `Category`). La liste des catégories n'est pas encore fixée. Par ailleurs, les commandes gardent un lien vers les produits vendus (ADR 0003) : il faut décider comment un produit disparaît du catalogue.

## Décision

1. Entité `Category` minimale : `id` (UUIDv7), `name` unique (`VARCHAR(100)`). Pas de slug, pas d'ordre d'affichage, pas de hiérarchie.
2. `Product.category` obligatoire (`NOT NULL`), `onDelete: RESTRICT`. Pas de relation inverse `Category.products` mappée.
3. Aucune catégorie n'est créée par la migration : elles seront saisies dans le back-office ou créées par les fixtures de l'étape 5, **une fois la liste décidée par l'utilisatrice**.
4. Un produit se **retire** du catalogue par `Product.active = false` (colonne `active`, défaut `true`). La suppression physique reste possible (les lignes de commande passent alors `product_id` à `NULL`), mais n'est pas le chemin normal. Le catalogue public (étape 6) ne liste que les produits actifs.

## Conséquences

- Les fixtures de l'étape 5 ne peuvent pas créer de produit sans catégorie : la liste des catégories doit être tranchée avant.
- Supprimer une catégorie qui contient encore des produits échoue (erreur de clé étrangère) : le back-office devra l'expliquer ou proposer de réaffecter les produits (étape 11).
- L'historique des ventes garde son lien vers le produit tant que celui-ci n'est que désactivé.

## Alternatives écartées

- **Enum PHP ou chaîne libre pour la catégorie** : écartée par la décision de l'utilisatrice (gestion dans le back-office).
- **Catégories hiérarchiques ou ManyToMany** : aucun besoin exprimé.
- **Catégorie facultative** : un piano sans catégorie n'a pas de sens dans un catalogue classé.
- **Suppression physique comme chemin normal** : casse le lien des lignes de commande vers le produit et les statistiques.
