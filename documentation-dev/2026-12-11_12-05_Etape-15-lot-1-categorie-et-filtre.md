# Étape 15, lot 1 : catégorie et filtre du catalogue

- **Date** : 2026-12-11 12:05
- **Branche** : feature/15/pianos-droits

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Orchestration, correctif du dépôt (paramètre UUID), deux assertions de test rendues indépendantes de l'ordre des paramètres, corrections PHPStan et style des tests, rédaction de la fiche |
| architecte | opus (claude-opus-5-5) | ADR 0011 passée à « acceptée » (toutes les recommandations), étape 15 dans `PLAN.md`, décision dans la mémoire — fait |
| dev-symfony | sonnet (claude-sonnet-5-5) | Enum `FormeDePiano`, `Category::$forme`/`$slug`, `CatalogueQuery`, dépôts, contrôleur, gabarits du filtre et de la fiche, `LangueExtension`, textes fr/en/ja, back-office des catégories, factories, `AppStory`, `InstallateurDeDemo` — fait |
| migrations | sonnet (claude-sonnet-5-5) | `Version20261211103448` (forme, slug rempli puis unique), appliquée en dev et test, `down` vérifié, schéma validé — fait |
| testeur | sonnet (claude-sonnet-5-5) | Environ 85 cas (unitaires, intégration, fonctionnels, back-office) ; a détecté le bug du filtre — fait |
| verificateur | haiku (claude-haiku-5-5) | 1er passage : ÉCHEC (PHPStan 8 erreurs et 1 style, dans les tests) ; 2e passage : OK, 958 tests |

**Échecs et reprises** :
- Bug du filtre (`ProductRepository::findActivePaginated()` : entité en paramètre liée comme chaîne RFC 4122 sur `BINARY(16)`, toujours 0 piano) détecté par `testeur`, corrigé par la session principale (`setParameter(..., $categorie->getId(), UuidType::NAME)`).
- Deux assertions de `FiltreParCategorieTest` exigeaient un ordre des paramètres de requête (et l'absence de `page=1`, déjà présent avant le lot) : rendues indépendantes de l'ordre.
- Premier `verificateur` en échec (PHPStan : assertions toujours vraies, type de retour ; style : `\count`) : tests corrigés par la session principale, second passage OK.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0011-pianos-droits-et-filtre-par-categorie.md` — modifié (acceptée)
- `PLAN.md` — modifié
- `migrations/Version20261211103448.php` — créé
- `src/Enum/FormeDePiano.php` — créé
- `src/Entity/Category.php` — modifié
- `src/Dto/CatalogueQuery.php` — modifié
- `src/Repository/CategoryRepository.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Controller/CatalogueController.php` — modifié
- `src/Controller/Admin/CategoryCrudController.php` — modifié
- `src/Twig/LangueExtension.php` — modifié
- `src/Factory/CategoryFactory.php` — modifié
- `src/Story/AppStory.php` — modifié
- `src/Demo/CatalogueDeDemo.php` — modifié
- `src/Demo/InstallateurDeDemo.php` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/catalogue/detail.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `translations/messages+intl-icu.fr.yaml` — modifié
- `translations/messages+intl-icu.en.yaml` — modifié
- `translations/messages+intl-icu.ja.yaml` — modifié
- `tests/Unit/Dto/CatalogueQueryTest.php` — créé
- `tests/Unit/Enum/FormeDePianoTest.php` — créé
- `tests/Unit/Entity/CategoryTest.php` — modifié
- `tests/Integration/Repository/CatalogueParCategorieTest.php` — créé
- `tests/Integration/Demo/InstallateurDeDemoCategorieTest.php` — créé
- `tests/Functional/FiltreParCategorieTest.php` — créé
- `tests/Functional/Admin/CategoriesFormeEtSlugTest.php` — créé
- `tests/Functional/Langue/TraductionsAnglaisJaponaisTest.php` — modifié
- `documentation-dev/2026-12-11_12-05_Etape-15-lot-1-categorie-et-filtre.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Catégories : forme (`queue`/`droit`, défaut `queue`) et slug français ASCII unique, calculé depuis le nom s'il est vide, non modifiable en back-office ; migration avec remplissage (`pianos-a-queue` pour la catégorie existante).
- Catalogue : `/?categorie=<slug>` (et `/en/`, `/ja/`), validé par `CatalogueQuery` ; slug inconnu, mal formé ou vide → 404 ; catégorie sans piano actif → 200 avec message ; filtre en liens simples avec `aria-current`, « Tous les pianos » par défaut, masqué s'il y a moins de deux catégories ayant des pianos actifs ; pagination, sélecteur de langue et `hreflang` gardent `categorie`.
- Fiche : lien de retour vers la catégorie du piano.
- Textes généralisés en fr/en/ja (titre « Maison Clavier — Pianos à queue et pianos droits », alt neutre « Piano {nom} », intro par forme, `panier.decouvrir`, clés du filtre).

## Raison

Étape 15 (ADR 0011, acceptée le 2026-12-11) : ajout des pianos droits au catalogue, lot 1 sur 4.

## Vérification

`verificateur` : **OK** (second passage) — lints, traductions complètes, `doctrine:schema:validate`, PHPStan, PHP-CS-Fixer, **958 tests verts** (+78), environ 6 min 40 en trois blocs. Contrôle visuel du filtre reporté au lot 4 (une seule catégorie en dev jusque-là).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » ; décision ADR 0011 et étape 15 (architecte).

## Message de commit proposé

```
feat: filtre du catalogue par catégorie (forme et slug de catégorie, migration), textes généralisés fr/en/ja, champs forme et slug en back-office, ADR 0011 acceptée et étape 15 planifiée (lot 1)
```
