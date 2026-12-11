# Fiche d'un piano : informations avant le clavier jouable sur mobile

- **Date** : 2026-12-11 09:51
- **Branche** : feature/14/traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Réordonnancement du gabarit, zones de grille, captures (Playwright en conteneur : 3 pianos × fr/en/ja × clair/sombre × 1280/860/390 px, 54 captures), rédaction de la fiche |
| verificateur | haiku (claude-haiku-5-5) | Lints (conteneur, Twig, YAML, traductions), aucune clé manquante en/ja, PHPStan sans erreur, PHP-CS-Fixer propre, 880 tests verts — OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `templates/catalogue/detail.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `documentation-dev/2026-12-11_09-51_Fiche-piano-informations-avant-le-clavier.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Ordre du document : image, informations (nom, catégorie, prix, stock, description, « Ajouter au panier »), puis clavier jouable ; l'enveloppe `.detail__main` est supprimée.
- À partir de 52rem : `grid-template-areas: "media info" "clavier info"` et `grid-template-rows: auto 1fr` ; disposition sur ordinateur inchangée (image puis clavier à gauche, informations à droite), sans vide entre l'image et le clavier quand les informations sont plus hautes que l'image.
- Sur mobile, l'ordre visuel, l'ordre de tabulation et l'ordre des lecteurs d'écran coïncident (pas de `order` CSS).

## Raison

Demande de l'utilisatrice : sur mobile, le nom, le prix et le bouton d'achat n'apparaissaient qu'après le clavier jouable.

## Vérification

`verificateur` : **OK** — lints, traductions complètes (en, ja), PHPStan, PHP-CS-Fixer, 880 tests verts. Contrôle visuel : 54 captures, disposition correcte partout.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
feat: fiche d'un piano, informations avant le clavier jouable sur mobile (ordre du document), clavier placé sous l'image sur ordinateur par zones de grille
```
