# Images de démo : silhouettes de piano à queue

- **Date** : 2026-12-02 13:32
- **Branche** : feature/05/conventions-de-code

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Cahier des charges du dessin, relecture des images témoins et captures du catalogue, demande d'alignement des claviers, fiche, mémoire |
| testeur | sonnet | Réécriture du générateur GD, adaptation de `AppStory`, images témoins contrôlées visuellement, fixtures rechargées : OK |
| testeur | sonnet | Reprise : claviers ancrés sur une ligne de base commune (85 % de la hauteur) : OK |
| verificateur | haiku | PHPUnit, lint du container, appels du générateur, base de dev, images non suivies par git, miniatures servies : **OK** |

**Échecs et reprises :** aucun échec. Une reprise d'amélioration : dans la 1re version, les pianos étaient centrés verticalement et les claviers ne s'alignaient pas d'une carte à l'autre.

## Fichier(s) modifié(s)

- `src/DataFixtures/ProductImageGenerator.php` — modifié (réécrit)
- `src/Story/AppStory.php` — modifié (appel `generate($length, $finish)`)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_13-32_Images-demo-silhouettes-piano.md` — créé

## Résumé des changements

- **Le dessin :** piano à queue vu de dessus, dessiné avec GD, en JPEG 1200×900.
  - Fond épicéa `#eee2c6`, la couleur de la page, avec une ombre plate.
  - Caisse en aile, tracée avec des courbes de Bézier : échine courbe et taille en S.
  - Couvercle ouvert : table d'harmonie, cadre en bronze, cordes, sommier.
  - Clavier : bande de feutre rouge, 52 touches blanches et 36 noires.
- **Le dessin suit les données** du piano :
  - la longueur de la caisse est proportionnelle à la longueur réelle (148 à 280 cm), la largeur est constante ;
  - la couleur de la caisse suit la finition : noir laqué ou ébène, noyer, acajou, palissandre.
- **Les claviers sont alignés** sur la même ligne de base, si bien que les pianos plus longs s'étendent vers le haut et se comparent d'un coup d'œil dans la grille.
- **Contraintes respectées :**
  - aucun texte dans l'image ;
  - anticrénelage par dessin agrandi 3 fois puis réduit avec `imagecopyresampled` ;
  - rendu déterministe ;
  - aucun téléchargement.
- **Nouvelle signature :** `generate(int $lengthCm, string $finish): ReplacingFile`.

## Raison

Demande de l'utilisatrice : les aplats avec du texte en police à chasse fixe détonnaient avec l'identité visuelle « univers piano ».

## Vérification

`verificateur` : **OK**.
- PHPUnit : 98 tests, 510 assertions.
- `lint:container` : OK.
- Un seul appel au générateur, avec la nouvelle signature.
- Base de dev `app` : 12 produits ; 11 JPEG générés et non suivis par git.
- Miniature Liip servie en 200.

## Mémoire

`.claude/MEMORY.md` : point ouvert sur les images de démo retiré, décision « images de démo » complétée.

## Message de commit proposé

```
feat: images de démo en silhouettes de piano à queue dessinées avec GD (longueur et finition pilotent le dessin, claviers alignés)
```
