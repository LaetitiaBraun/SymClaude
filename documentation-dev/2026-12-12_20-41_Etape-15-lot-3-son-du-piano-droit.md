# Étape 15, lot 3 : son du piano droit

- **Date** : 2026-12-12 20:41
- **Branche** : feature/15/pianos-droits

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, relecture du diff de `piano.js` (branche queue inchangée), contrôle syntaxique JS (conteneur `node:22-alpine`, `node --check` : OK), fiche et mémoire |
| dev-symfony | sonnet | `VoixDePiano` (bornes par forme, `voix()`), fonction Twig `forme_piano`, attributs de forme, profil sonore droit dans `piano.js`, deux contrôleurs Stimulus ; 25 tests ciblés verts |
| testeur | sonnet | 15 tests ajoutés (12 unitaires, 3 fonctionnels) ; 38 tests verts dans les fichiers touchés |
| verificateur | haiku | OK : lints, PHPStan, PHP-CS-Fixer, **977 tests verts** ; contrôle JS impossible (pas de `node`), fait ensuite par la session principale |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Catalogue/VoixDePiano.php` — modifié
- `src/Twig/VoixDePianoExtension.php` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/catalogue/_clavier.html.twig` — modifié
- `assets/audio/piano.js` — modifié
- `assets/controllers/piano_son_controller.js` — modifié
- `assets/controllers/clavier_controller.js` — modifié
- `tests/Unit/Catalogue/VoixDePianoTest.php` — modifié
- `tests/Functional/CatalogueControllerTest.php` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `VoixDePiano::voix(Product)` renvoie `forme` et `cote` ; cote lue (« NNN cm ») bornée selon la forme de la catégorie : queue [140, 310], défaut [150, 280] (inchangé) ; droit [100, 140], défaut [110, 132]. `longueurEnCm()` conservé.
- Twig : `longueur_piano` gardé (tient compte de la forme), `forme_piano` ajouté ; attributs `data-piano-son-forme-value` (carte du catalogue) et `data-clavier-forme-value` (clavier jouable).
- `piano.js` : `profil(cote, forme = 'queue')` ; queue inchangé ; droit : longueur équivalente 140 + 60·t avec t = (H − 100) / 40, déclin × 0,75, affaiblissement des harmoniques − 0,15 ; constantes `DROIT_*` pour le réglage à l'oreille ; `jouerArpege()` et `jouerNote()` reçoivent la forme.
- Comportements inchangés : survol seulement sur les cartes, son coupé par défaut, clavier de 4 octaves, noms de notes par langue.
- La cote n'est lue qu'à trois chiffres (« 90 cm » ignoré → défaut) : sans conséquence, un piano droit mesure au moins 100 cm.

## Raison

ADR 0011 § 5 : sans la forme, une cote de piano droit (« 121 cm ») était ramenée à 140 et sonnait comme un petit crapaud.

## Vérification

`verificateur` : **OK** — 977 tests verts (170 + 470 + 337), lints, PHPStan et PHP-CS-Fixer sans erreur. Syntaxe des trois fichiers JS vérifiée par `node --check` (OK). Écoute par l'utilisatrice à faire, en pratique après le lot 4 (aucun piano droit dans la démo avant).

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise).

## Message de commit proposé

```
feat: son du piano droit (cote bornée selon la forme de la catégorie, profil sonore plus court et plus direct, forme transmise au survol et au clavier jouable), tests (lot 3)
```
