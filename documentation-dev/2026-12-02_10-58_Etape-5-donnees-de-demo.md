# Étape 5 : données de démo

- **Date** : 2026-12-02 10:58
- **Branche** : feature/05/conventions-de-code

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; questions à l'utilisatrice (catégories, images, branche) ; choix de reporter les commandes de démo ; mise à jour d'`overview.md`, de `PLAN.md` et de la mémoire ; rédaction de la fiche |
| testeur | sonnet | Factories, story, générateur d'images, chargement et miniatures vérifiés : OK. Test d'intégration écrit mais désactivé (base de test inaccessible) |
| verificateur | haiku | PHPUnit, lints, schéma, fixtures, contrôles SQL, compilation du conteneur prod, contrôles statiques, `git status` : verdict **OK** |

**Échecs et reprises** : aucun échec d'agent. Deux hypothèses de la consigne étaient fausses, et `testeur` les a corrigées :
- Vich ignore un `File` simple hors requête HTTP : il faut un `ReplacingFile` ;
- `#[AsFixture]` n'enregistre la story que pour `--group=main` : `AppFixtures` appelle donc `AppStory::load()`.

## Fichier(s) modifié(s)

- `src/Factory/CategoryFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Factory/UserFactory.php` — créé
- `src/DataFixtures/ProductImageGenerator.php` — créé
- `src/DataFixtures/AppFixtures.php` — modifié
- `src/Story/AppStory.php` — modifié
- `config/packages/zenstruck_foundry.yaml` — modifié
- `tests/Integration/AppStoryTest.php.disabled` — créé
- `docs/architecture/overview.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_10-58_Etape-5-donnees-de-demo.md` — créé

## Résumé des changements

- **Choix de l'utilisatrice :** une seule catégorie, « Pianos à queue » ; images générées avec GD ; nouvelle branche.
- **Factories Foundry :** `CategoryFactory`, `ProductFactory` (prix en centimes `int`), `UserFactory` (mot de passe haché, état `admin()`). Faker en `fr_FR`. Pas de factory `Order` ni `OrderItem` : les commandes de démo exigeraient `setMarking()` hors du workflow, elles sont donc reportées à l'étape 9.
- **`AppStory`** :
  - 1 catégorie ;
  - 12 pianos à queue de marques fictives (du crapaud de 148 cm au grand queue de concert de 280 cm), de 16 500 € à 180 000 € ;
  - 2 produits en rupture de stock, 1 inactif ;
  - 3 comptes de dev : `admin@example.com` (ROLE_ADMIN), `client1@example.com` et `client2@example.com`, mot de passe `password`, réservé au dev.
- **Images :** `ProductImageGenerator` crée un JPEG de 1200×900 avec GD (sans accents, car la police intégrée ne les gère pas) et le passe à Vich en `ReplacingFile`. En dev, la story vide d'abord `public/uploads/products/` (sauf `.gitkeep`), parce que la purge SQL ne déclenche pas Vich. En test, aucune image n'est générée ni purgée.
- **Test d'intégration `AppStoryTest`** (comptes, prix, stock, rôles, mot de passe) : écrit, mais laissé en `.disabled`. L'utilisateur MariaDB `app` n'a pas de droits sur `app_test`, et l'extension Foundry ferait alors échouer toute la suite.
- **`overview.md`** : lignes fixtures, Foundry et `src/Factory/` en « En place », étape 5 « Fait ».

## Raison

Étape 5 de `PLAN.md` : disposer d'un catalogue de démo réaliste, avec des images et des comptes, pour développer le catalogue public (étape 6), l'authentification (étape 7) et le panier (étape 8).

## Vérification

`verificateur` : **OK**.
- PHPUnit : 20 tests, 38 assertions.
- Lints container, Twig et YAML : OK.
- `schema:validate` et `migrations:status` : à jour.
- `fixtures:load` : 1 catégorie, 12 produits, 3 utilisateurs, 0 commande, aucune image nulle, 12 fichiers et `.gitkeep` présents.
- Conteneur **prod** compilé sans erreur.
- `strict_types` présent, aucun `float`, aucun `setMarking` ni `setStatus`, aucune vraie marque de piano.
- Aucune image suivie par git.

Le test d'intégration n'a pas été exécuté (base de test inaccessible).

**Vérification complémentaire des étapes 4 et 5 (session principale, à la demande de l'utilisatrice) : OK.**
- Mêmes contrôles relancés : PHPUnit, lints, schéma, migrations, comptes en base.
- Types SQL des identifiants et des montants, et clauses `ON DELETE`, lus dans `information_schema`.
- Les 12 fichiers d'image en base existent sur le disque.
- Nginx sert l'image produit (200), la miniature en cache (200) et la miniature à la demande (302 vers le cache).

Deux remarques non bloquantes, ajoutées aux points ouverts de la mémoire :
- droits `0666` / `0777` posés par Vich et Liip ;
- URL Liip sans port en ligne de commande (`framework.router.default_uri`).

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » et « À faire » mis à jour, avec une tâche `devops` pour la base de test ;
- « Décisions » : données de démo et points techniques Vich / Foundry ;
- « Points ouverts » : le point sur la liste des catégories est retiré, car il est tranché.

## Message de commit proposé

```
feat: données de démo (factories Foundry, story de pianos à queue, images générées avec GD, comptes de dev)
```
