# Étape 15, lot 4 : démo des pianos droits et documentation

- **Date** : 2026-12-12 21:53
- **Branche** : feature/15/pianos-droits

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, contrôle du diff (liste des pianos à queue intacte), rechargement de la démo de dev et contrôles HTTP, correction de la description de `app:demo:installer`, fiche et mémoire |
| dev-symfony | sonnet | `CategorieDeDemo`, `CatalogueDeDemo` (2 catégories, 24 pianos), `PianoDeDemo` (`coteCm`, forme, types et descriptions des pianos droits), `InstallateurDeDemo`, `AppStory` ; tests existants adaptés ; tests ciblés verts |
| testeur | sonnet | `CatalogueDeDemoTest` (UUID des 12 pianos à queue figés), `PianoDeDemoTest`, `ReinitialisationStockDeDemoTest`, installateur sur base existante, `AppStoryTest` ; 49 tests verts |
| verificateur | haiku | OK : lints, `schema:validate`, PHPStan, PHP-CS-Fixer, **991 tests verts** (lots 3 et 4 ensemble ; 89 s + 215 s + 143 s) |
| redacteur-docs | haiku | `database-schema.md`, `overview.md`, `vps-preprod.md`, `README.md` |

**Échecs et reprises** : aucun. Signalé par `redacteur-docs` et corrigé par la session principale : description de `app:demo:installer` (« 1 catégorie, 12 pianos ») périmée.

## Fichier(s) modifié(s)

- `src/Demo/CategorieDeDemo.php` — créé
- `src/Demo/CatalogueDeDemo.php` — modifié
- `src/Demo/PianoDeDemo.php` — modifié
- `src/Demo/InstallateurDeDemo.php` — modifié
- `src/Story/AppStory.php` — modifié
- `src/Command/InstallerDemoCommand.php` — modifié
- `tests/Unit/Demo/CatalogueDeDemoTest.php` — créé
- `tests/Unit/Demo/PianoDeDemoTest.php` — créé
- `tests/Integration/Demo/ReinitialisationStockDeDemoTest.php` — créé
- `tests/Integration/Demo/InstallateurDeDemoCategorieTest.php` — modifié
- `tests/Integration/AppStoryTest.php` — modifié
- `tests/Integration/Command/CommandesDeDemoTest.php` — modifié
- `docs/architecture/database-schema.md` — modifié
- `docs/architecture/overview.md` — modifié
- `docs/devops/vps-preprod.md` — modifié
- `README.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Démo : catégories `pianos-a-queue` et `pianos-droits` ; 12 pianos droits aux rangs 12 à 23 (liste de l'ADR § 6, un en rupture, un inactif) ; les 12 pianos à queue ni réordonnés ni modifiés (UUID et URL inchangés, figés par test).
- Descriptions des pianos droits en fr/en/ja avec la hauteur « NNN cm » ; descriptions des pianos à queue inchangées au caractère près.
- `InstallateurDeDemo` : catégories cherchées par slug puis par nom français ; sur une installation existante, crée 1 catégorie et 12 pianos, sans toucher à l'existant ; idempotent.
- Démo de dev rechargée : 2 catégories × 12 pianos (11 actifs chacune), 24 images ; `/?categorie=pianos-droits` en 200 en fr, en, ja ; cartes avec `data-piano-son-forme-value="droit"` et la hauteur.
- Documentation de l'étape 15 (schéma, vue d'ensemble, préproduction : lancer `app:demo:installer` après le déploiement, README).

## Raison

ADR 0011, lot 4 : la démo doit présenter autant de pianos droits que de pianos à queue.

## Vérification

`verificateur` : **OK** — 991 tests verts, lints, `doctrine:schema:validate`, PHPStan et PHP-CS-Fixer sans erreur. Correction de la description de la commande (texte seul) contrôlée par `composer cs` et `list app:demo`. Restent : contrôle visuel et écoute par l'utilisatrice.

Point noté par `redacteur-docs` (non bloquant) : pendant la bascule de déploiement, l'ancienne version ne connaît pas `category.slug` (NOT NULL) ; créer une catégorie en back-office dans cette fenêtre échouerait.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, À faire).

## Message de commit proposé

```
feat: démo des pianos droits (catégorie « Pianos droits », 12 pianos aux rangs 12 à 23, installation et fixtures selon la forme, UUID des pianos à queue figés), documentation de l'étape 15 (lot 4)
```
