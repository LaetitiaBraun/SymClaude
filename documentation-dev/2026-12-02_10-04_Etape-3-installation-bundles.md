# Étape 3 : installation des bundles

- **Date** : 2026-12-02 10:04
- **Branche** : feature/03-install-dev-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, relecture de `config/bundles.php` et des configurations, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | Installation et configuration minimale des bundles : OK |
| verificateur | haiku | Lints, PHPUnit, `composer validate`, `cache:clear`, `debug:config` Vich/Liip, HTTP : verdict OK |

**Échecs et reprises** : `dev-symfony` a corrompu `config/bundles.php` en éditant avec `sed` (antislashs mal échappés), puis l'a corrigé lui-même avec l'outil Edit. Relecture de la session principale : fichier sain, 20 bundles déclarés.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié (régénéré automatiquement)
- `importmap.php` — modifié
- `assets/controllers.json` — modifié
- `phpunit.dist.xml` — modifié
- `.gitignore` — modifié
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/liip_imagine.yaml` — créé
- `config/packages/twig_component.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/routes/liip_imagine.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `public/uploads/products/.gitkeep` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_10-04_Etape-3-installation-bundles.md` — créé

## Résumé des changements

- Versions installées : `vich/uploader-bundle` 3.0.0, `liip/imagine-bundle` 2.19.0, `easycorp/easyadmin-bundle` 5.10.4, `symfony/ux-twig-component` 3.8.0, `symfony/ux-live-component` 3.8.1, `symfony/ux-turbo` 3.8.0 (déjà présent), `symfony/workflow` 7.4.24. En `--dev` : `doctrine/doctrine-fixtures-bundle` 4.3.1 et `zenstruck/foundry` 2.17.1. Dépendance utile ajoutée : `symfony/uid` 7.4.21.
- Vich : driver `orm`, métadonnées par attributs, mapping `products` vers `public/uploads/products` (`/uploads/products`), `SmartUniqueNamer`, suppression des fichiers à la mise à jour et à la suppression.
- Liip : driver `gd`, cache dans `public/media/cache`, chargement depuis `public/uploads/products`, filtres `product_thumb` (150×150) et `product_card` (400×300).
- Les recettes de Vich et de Liip sont ignorées (dépôt `recipes-contrib` non activé) : bundles enregistrés et configurés à la main.
- Workflow et EasyAdmin : installés seulement (`order_process` à l'étape 9, Dashboard à l'étape 11).
- `.gitignore` : le contenu de `public/uploads/` est ignoré, sauf `public/uploads/products/.gitkeep`.
- `declare(strict_types=1);` ajouté aux fichiers générés par les recettes (`AppFixtures`, `AppStory`).
- `compose.yaml`, `docker/` et `.env.local` n'ont pas été modifiés. Aucune entité, aucune migration.

## Raison

Étape 3 de `PLAN.md` : installer les bundles de la stack cible (CLAUDE.md §2.2) avant le modèle de données (étape 4).

## Vérification

`verificateur` : **OK**. Lints container / Twig / YAML (32 fichiers) OK ; PHPUnit démarre sans erreur (« No tests executed ») ; `composer validate` et `cache:clear` OK ; mapping Vich et filtres Liip présents ; `http://localhost:8000` répond 404 (attendu). Non vérifié : la génération réelle d'une miniature, faute d'image et d'entité à ce stade.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire » et « Décisions » mis à jour.

## Message de commit proposé

```
feat: installer et configurer les bundles (Vich, Liip, EasyAdmin 5, UX, Workflow, Foundry)
```
