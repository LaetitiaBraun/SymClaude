# Étape 15, lot 2 : image 3D du piano droit

- **Date** : 2026-12-12 20:08
- **Branche** : feature/15/pianos-droits

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| (session du 2026-12-11, 12:11 à 13:52) | non consigné | Écriture du code du lot 2 (extraction du code commun, dessin du piano droit, tests) ; session interrompue avant vérification, sans fiche ni compte rendu |
| session principale | opus | Reprise : état du dépôt, images d'essai générées et contrôlées (4 pianos droits, 1 piano à queue), rédaction de la fiche et de la mémoire |
| verificateur | haiku | OK : lints (conteneur, Twig, YAML, traductions), PHPStan niveau 6, PHP-CS-Fixer, 964 tests verts en trois blocs |

**Échecs et reprises** : le code avait été écrit sans être vérifié ni consigné (session interrompue le 2026-12-11) ; repris et vérifié le 2026-12-12.

## Fichier(s) modifié(s)

- `src/Demo/DessinCommun.php` — créé
- `src/Demo/DessinPianoDroit.php` — créé
- `src/Demo/ProductImageGenerator.php` — modifié
- `tests/Unit/Demo/ProductImageGeneratorTest.php` — modifié

## Résumé des changements

- `DessinCommun` : code partagé par les deux formes (couleurs des finitions, canevas suréchantillonné, encodage JPEG 1200×900).
- `DessinPianoDroit` : rendu 3D du piano droit dans le style des pianos à queue (couvercle fermé, caméra plus frontale, pupitre, joues arrondies, panneau inférieur, trois pédales dorées), cadrage selon la hauteur (console, piano d'étude, piano de studio), couleur selon la finition, rendu déterministe.
- `ProductImageGenerator::generate(int $coteCm, string $finish, FormeDePiano $forme = FormeDePiano::Queue)` : choisit le dessin selon la forme.
- Tests : empreintes des images de pianos à queue relevées avant l'extraction (images inchangées), JPEG 1200×900, déterminisme, différence avec le piano à queue, cadrage des trois tailles, couleur selon la finition.
- Images d'essai dans `var/essais-droit/` (non versionné) : style cohérent ; petits points rouges visibles entre les touches noires (feutre repris du piano à queue), à retirer si l'utilisatrice le souhaite.

## Raison

ADR 0011, lot 2 : les pianos droits de la démo doivent avoir une image 3D dans le même style que les pianos à queue, sans changer celles-ci.

## Vérification

`verificateur` : **OK** — 964 tests verts (Admin 170, Integration/Unit/Architecture 460, reste de Functional 334), `ProductImageGeneratorTest` seul : 10 tests verts ; lints, PHPStan et PHP-CS-Fixer sans erreur.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise).

## Message de commit proposé

```
feat: image 3D du piano droit dans le style des pianos à queue (code de dessin commun extrait, images des pianos à queue inchangées, forme de piano en paramètre du générateur), tests (lot 2)
```
