# Images de démo en 3D (pianos à queue vus en perspective)

- **Date** : 2026-12-04 11:33
- **Branche** : feature/12/qualité-sécurité

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | réécriture du générateur d'images (session de 10 h 57 à 11 h 01), rechargement des fixtures, contrôle visuel des 12 images (planche contact), rédaction de la fiche |
| verificateur | haiku | lint conteneur / Twig / YAML OK ; `tests/Unit/DataFixtures/` 9 tests, 50 assertions OK ; suite complète 506 tests, 1782 assertions OK (3 min 03 s) ; `strict_types` présent dans les 4 fichiers |

**Échecs et reprises** : aucun. La suite complète de `verificateur` a été passée en arrière-plan par l'outil au bout de 180 s ; elle n'a pas été relancée et a été attendue jusqu'à sa fin.

## Fichier(s) modifié(s)

- `src/DataFixtures/ProductImageGenerator.php` — modifié
- `src/DataFixtures/PianoCamera.php` — créé
- `src/DataFixtures/PianoCanvas.php` — créé
- `tests/Unit/DataFixtures/ProductImageGeneratorTest.php` — créé

## Résumé des changements

- Les silhouettes vues de dessus sont remplacées par un rendu 3D en GD : piano à queue vu du côté des aigus, en légère plongée, sur fond sombre avec une ombre au sol.
- `PianoCamera` : projection perspective d'un point du monde (en cm) vers l'image (azimut 38°, inclinaison 31°, perspective faible).
- `PianoCanvas` : dessin de polygones, segments, boîtes et prismes 3D à travers la caméra, sur un canevas suréchantillonné.
- `ProductImageGenerator` : même signature publique `generate(int $lengthCm, string $finish)`. Il dessine la caisse (parois, ceinture laquée), le couvercle ouvert et sa béquille, le cadre en fonte, les cordes, les étouffoirs, le clavier, le pupitre, les pieds et la lyre. La caméra et l'échelle sont ajustées à la longueur du piano pour qu'il reste toujours cadré. Les images sont des JPEG de 1200×900.
- Tests unitaires : format et taille du JPEG, couleur de la caisse selon la finition, effet de la longueur sur le rendu et le cadrage, rendu identique d'une exécution à l'autre et pianos dans le cadre.

## Raison

Donner au catalogue des visuels plus réalistes et plus élégants que les silhouettes, en accord avec le design épuré, tout en restant sans téléchargement (images générées avec GD, choix de l'utilisatrice du 2026-12-02).

## Vérification

`verificateur` : **OK**. Lint du conteneur, de Twig (34 fichiers) et de YAML (34 fichiers) ; 506 tests, 1782 assertions.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise et décision « Images de démo ».

## Message de commit proposé

```
feat: images de démo en 3D (pianos à queue en perspective dessinés avec GD, caméra et canevas dédiés, tests du générateur)
```
