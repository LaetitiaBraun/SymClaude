# Fiche d'un piano : image qui déborde sur le texte

- **Date** : 2026-12-11 09:42
- **Branche** : feature/14/traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Captures de la fiche détail (Playwright en conteneur : 3 pianos × fr/en/ja × clair/sombre × 1280/390 px), diagnostic, correctif CSS, nouvelles captures, rédaction de la fiche |
| verificateur | haiku (claude-haiku-5-5) | Lints (conteneur, Twig, YAML, traductions), aucune clé manquante en/ja, PHPStan sans erreur, PHP-CS-Fixer propre, 880 tests verts — OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `assets/styles/app.css` — modifié
- `documentation-dev/2026-12-11_09-42_Fiche-piano-image-qui-deborde.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `.detail` : `grid-template-columns: minmax(0, 1fr)` (mobile) et `minmax(0, 3fr) minmax(0, 2fr)` (à partir de 52rem) au lieu de `3fr 2fr`.
- `.detail__main` : `grid-template-columns: minmax(0, 1fr)`.
- Le clavier jouable (4 octaves, environ 860 px) défile désormais dans son cadre ; l'image reste dans sa colonne.

## Raison

Signalé par l'utilisatrice : sur la fiche d'un piano, l'image recouvrait le titre, le prix et la description sur ordinateur (texte caché en mode clair, visible par transparence de contraste en mode sombre), et la page débordait de l'écran sur mobile (environ 880 px pour 390 px), dans les trois langues. Cause : une piste de grille `fr` a pour minimum la largeur de son contenu (`minmax(auto, …)`) ; la colonne prenait la largeur du clavier jouable et l'image, en `width: 100%`, s'élargissait avec elle.

## Vérification

`verificateur` : **OK** — lints, traductions complètes (en, ja), PHPStan, PHP-CS-Fixer, 880 tests verts. Contrôle visuel : 36 captures avant et après, défaut présent partout avant, absent partout après.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
fix: fiche d'un piano, colonnes de grille en minmax(0, …) pour que le clavier jouable défile au lieu d'élargir l'image par-dessus le texte (ordinateur) et la page (mobile)
```
