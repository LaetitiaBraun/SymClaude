# Refonte visuelle « univers piano »

- **Date** : 2026-12-02 13:22
- **Branche** : feature/05/conventions-de-code

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Direction artistique, réécriture du CSS et retouches des gabarits, contrôle par captures d'écran (Edge en mode headless : clair, sombre, 600 px, page de connexion, fiche piano), fiche, mémoire |
| verificateur | haiku | PHPUnit, lints, codes HTTP, feuille de style servie, absence de ressource externe : **OK** |

**Échecs et reprises :**
- La capture à 390 px semblait déborder. La cause est la largeur minimale du navigateur en mode headless, pas le CSS : à 600 px, aucun débordement.
- Les chiffres elzéviriens donnaient « K₁55 » dans les noms de modèles. Ils ont été retirés au profit des chiffres alignés.

## Fichier(s) modifié(s)

- `assets/styles/app.css` — modifié (réécrit)
- `templates/base.html.twig` — modifié (en-tête : cylindre laqué, navigation, clavier décoratif)
- `templates/catalogue/index.html.twig` — modifié (introduction, classe `card__status`)
- `templates/catalogue/detail.html.twig` — modifié (catégorie sous le titre, lien retour)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_13-22_Design-univers-piano.md` — créé

## Résumé des changements

- **Élément signature :** l'en-tête montre le piano vu depuis la banquette.
  - Cylindre en laque noire, avec « Maison Clavier » doré en petites capitales au centre, comme le nom d'un facteur.
  - Bande de feutre rouge.
  - Clavier dessiné en CSS pur : motif d'octave avec 2 puis 3 touches noires, qui commence sur un la comme un 88 touches. Il est décoratif (`aria-hidden`).
- **Palette tirée de l'instrument :**
  - épicéa de la table d'harmonie (fond) ;
  - ivoire des touches (panneaux, champs) ;
  - laque (texte, boutons) ;
  - feutre des marteaux (liens, focus) ;
  - bronze du cadre en fonte (dorures).
- **Mode sombre :** fond laqué, liens et filets dorés, boutons en touches blanches.
- **Typographie :** Palatino (pile système, sans téléchargement ni CDN) pour tout le site.
- **Catalogue :**
  - grand titre et phrase d'introduction ;
  - chaque fiche est présentée comme une ligne de programme de concert : le nom et le prix sont reliés par des points de conduite, au-dessus d'un filet laqué ;
  - plus d'ombres ni de cartes arrondies.
- **Fiche d'un piano :** la catégorie apparaît en italique sous le titre, à la place de l'étiquette en majuscules.
- **Disponibilité :** du texte en italique remplace les pastilles.
- **Boutons :** ils ont la forme d'une touche noire, avec les coins arrondis à l'avant, et s'enfoncent au clic. Cet effet est désactivé avec `prefers-reduced-motion`.
- **Inchangé :** les classes et les textes utilisés par les tests, le focus visible et le lien d'évitement.

## Raison

Demande de l'utilisatrice, avant l'étape 8 : un design qui évoque vraiment l'univers du piano.

## Vérification

`verificateur` : **OK**.
- PHPUnit : 98 tests, 510 assertions.
- Lints Twig, container et YAML : OK.
- HTTP : `/`, `/connexion`, `/inscription` et une fiche piano répondent 200.
- La feuille de style servie par AssetMapper contient le clavier.
- Aucune URL externe, aucun `@import` ni `@font-face`.

## Mémoire

`.claude/MEMORY.md` :
- « Décisions » : identité visuelle « intérieur du piano » ;
- « Points ouverts » : images de démo à harmoniser.

## Message de commit proposé

```
style: identité visuelle « univers piano » (en-tête clavier en CSS, palette de l'instrument, Palatino, catalogue en programme de concert)
```
