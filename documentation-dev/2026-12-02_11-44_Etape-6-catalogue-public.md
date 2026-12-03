# Étape 6 : catalogue public (et base de test)

- **Date** : 2026-12-02 11:44
- **Branche** : feature/05/conventions-de-code

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; questions à l'utilisatrice (commit préalable, style CSS, nom du site, base de test) ; relecture du contrôleur, du DTO, du repository et de l'extension de prix ; arrêt d'un `verificateur` bloqué ; remplacement des vraies marques de piano dans les tests ; mise à jour d'`overview.md`, de `PLAN.md` et de la mémoire ; rédaction de la fiche |
| dev-symfony | sonnet | Layout, CSS maison, contrôleur, DTO, repository, extension Twig `prix`, templates, filtre Liip `product_detail` : OK |
| verificateur | haiku | 1re vérification de l'étape 6 : **bloquée**, sans compte rendu, arrêtée à la demande de l'utilisatrice |
| devops | sonnet | Droits MariaDB sur `app_test%` (script d'init + `GRANT` sur le volume existant), base `app_test` créée et migrée, doc Docker : OK |
| verificateur | haiku | 2e vérification (étape 6 + base de test), commandes limitées en temps : **OK** |
| testeur | sonnet | Test de la story réactivé, tests unitaires du filtre `prix`, 13 tests fonctionnels du catalogue : OK (46 tests) |
| verificateur | haiku | Vérification finale : **OK** |

**Échecs et reprises :**
- La 1re vérification est restée bloquée, cause inconnue, probablement le rechargement des fixtures ou le cache de prod. Elle a été arrêtée, puis relancée avec `timeout` sur chaque commande et un périmètre réduit : OK. Aucune commande résiduelle n'est restée dans le conteneur. Le seul `docker compose exec php bash` encore ouvert était antérieur, probablement le terminal de l'utilisatrice, et je n'y ai pas touché.
- `testeur` avait utilisé de vraies marques de piano (Steinway, Bechstein, Yamaha, Fazioli, Bösendorfer) comme noms de produits dans les tests. La session principale les a remplacées par des noms fictifs, pour respecter la décision « marques fictives ». Les tests restent verts.

## Fichier(s) modifié(s)

- `templates/base.html.twig` — modifié
- `templates/catalogue/index.html.twig` — créé
- `templates/catalogue/detail.html.twig` — créé
- `templates/catalogue/_image.html.twig` — créé
- `templates/bundles/TwigBundle/Exception/error404.html.twig` — créé
- `assets/app.js` — modifié
- `assets/styles/app.css` — modifié
- `public/favicon.svg` — créé
- `config/packages/liip_imagine.yaml` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Controller/CatalogueController.php` — créé
- `src/Dto/CatalogueQuery.php` — créé
- `src/Twig/PriceExtension.php` — créé
- `compose.yaml` — modifié
- `docker/mariadb/init/01-test-database.sh` — créé
- `docs/devops/docker-setup.md` — modifié
- `tests/Integration/AppStoryTest.php` — renommé (depuis `AppStoryTest.php.disabled`)
- `tests/Unit/Twig/PriceExtensionTest.php` — créé
- `tests/Functional/CatalogueControllerTest.php` — créé
- `docs/architecture/overview.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_11-44_Etape-6-catalogue-public.md` — créé

## Résumé des changements

- **Choix de l'utilisatrice :** CSS maison sans dépendance ; nom du site « Maison Clavier » (proposé par `dev-symfony`, validé) ; base de test confiée à `devops`.
- **Layout :**
  - `lang="fr"`, viewport, lien d'évitement, en-tête et navigation, zone de messages flash, pied de page, favicon SVG ;
  - code FrankenPHP hot reload retiré (il chargeait des scripts depuis un CDN), ainsi que le `console.log` de bienvenue.
- **CSS maison :** variables, mode sombre, grille `auto-fill`/`minmax`, détail en deux colonnes sur grand écran, badges, `:focus-visible`, `prefers-reduced-motion`, pagination.
- **Liste `app_catalogue` (`/`) :**
  - seulement les produits actifs, triés par nom puis par id (ordre stable), 12 par page avec le `Paginator` Doctrine et la catégorie chargée en jointure ;
  - `page` validée par le DTO `readonly` `CatalogueQuery` (`#[MapQueryString]`) ; page invalide ou hors bornes : 404 ;
  - miniature `product_card`, badge « En rupture de stock », image de remplacement si le produit n'en a pas.
- **Détail `app_piano_detail` (`/piano/{uuid}`) :**
  - `#[MapEntity(expr: 'repository.findActiveById(id)')]` : 404 si le produit est inactif ou inconnu, ou si l'id est mal formé ;
  - nouveau filtre Liip `product_detail` (900×675) ;
  - description échappée (`nl2br`) ;
  - emplacement commenté pour le bouton panier (étape 8).
- **Filtre Twig `prix` :** « 16 500,00 € », calcul uniquement avec des entiers (`intdiv`, `%02d`), espace fine insécable pour les milliers et espace insécable avant « € ».
- **Base de test :**
  - script `docker/mariadb/init/01-test-database.sh`, qui lit `MARIADB_DATABASE` et `MARIADB_USER`, est rejouable, et a été testé sur un conteneur jetable ;
  - `GRANT` appliqué à la main sur le volume existant ;
  - `app_test` créée et migrée.

  L'environnement test pointe bien vers `app_test`. La base de dev est intacte (12 produits).
- **Tests :**
  - 46 tests (207 assertions) ;
  - story réactivée ;
  - 8 tests du filtre `prix` ;
  - 13 tests fonctionnels du catalogue : produits actifs, tri, badge, pagination, 404, image de remplacement, URL de miniature.

## Raison

Étape 6 de `PLAN.md` : catalogue public consultable. La base de test était nécessaire pour couvrir le catalogue par des tests fonctionnels et réactiver le test de la story.

## Vérification

`verificateur` (vérification finale) : **OK**.
- PHPUnit : 46 tests, 207 assertions, sans deprecation.
- La base de dev reste `app`, avec 12 produits.
- Lints container, Twig et YAML : OK.
- Contrôles statiques sur les tests : `strict_types`, `final class`, aucune vraie marque, aucun `float`.
- Aucune image ni aucun cache suivis par git.

La 2e vérification avait déjà validé les 9 codes HTTP attendus (200 et 404), les 11 cartes, l'absence de ressource externe, l'isolation `app_test` / `app` et l'absence de secret dans le script d'init.

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » et « À faire » mis à jour ;
- « Décisions » : catalogue, nom du site, base de test, piège `createClient()` avant les factories, réflexe `timeout` pour les vérifications.

## Message de commit proposé

Deux commits possibles :

```
chore: base de test MariaDB (script d'init des droits app_test%, doc docker-setup)
```

```
feat: catalogue public (liste paginée, détail par UUID, filtre prix, layout et CSS maison, tests fonctionnels)
```
