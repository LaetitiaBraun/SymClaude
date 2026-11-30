# Étape 2 — Squelette Symfony 7.4 LTS

- **Date** : 2026-11-30 16:23
- **Branche** : feature/03-install-dev-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, arbitrage `config/reference.php` (avec l'utilisateur), mise à jour de `CLAUDE.md`, `.gitignore`, `PLAN.md` et de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | génération du squelette `--webapp` dans le conteneur php, configuration `.env` — OK |
| verificateur | haiku | 1er passage — ÉCHEC : `strict_types` absent des fichiers PHP du squelette, contrainte `php >=8.2` |
| dev-symfony | sonnet | correctifs : `strict_types` ajouté partout, `php >=8.5`, `composer update --lock` — OK |
| verificateur | haiku | 2e passage — ÉCHEC sur le seul `config/reference.php` (fichier régénéré par Symfony, déclaration effacée) ; tout le reste OK |

**Échecs et reprises** : deux verdicts ÉCHEC de `verificateur`. Le premier a été renvoyé à `dev-symfony`, qui l'a corrigé. Le second porte sur `config/reference.php` : Symfony régénère ce fichier et efface la déclaration. Avec l'accord de l'utilisateur, il est exempté de la règle `strict_types` (exception documentée dans `CLAUDE.md` §2.2), ce qui lève l'écart.

## Fichier(s) modifié(s)

- `bin/` — créé
- `config/` — créé
- `public/` — créé
- `src/` — créé
- `templates/` — créé
- `tests/` — créé
- `translations/` — créé
- `migrations/` — créé
- `assets/` — créé
- `composer.json` — créé
- `composer.lock` — créé
- `symfony.lock` — créé
- `importmap.php` — créé
- `.env` — créé
- `.env.test` — créé
- `phpunit.dist.xml` — créé
- `.editorconfig` — créé
- `LICENSE` — créé
- `.gitignore` — modifié
- `CLAUDE.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-11-30_16-23_Etape-2-squelette-symfony.md` — créé

Non versionnés : `.env.local` (`APP_SECRET`), `vendor/`, `var/`.

## Résumé des changements

- Squelette créé dans `/tmp/sf` du conteneur, puis `composer.json` et `LICENSE` copiés à la racine sans rien écraser. `composer require webapp` lancé ensuite à la racine.
- Versions : Symfony 7.4.25 LTS, Doctrine ORM 3.8.0, DoctrineBundle 3.4.2, AssetMapper 7.4.24, Stimulus 3.8.0, ux-turbo 3.8.0. Pas de Node.js ni d'Encore.
- Recettes Docker de Flex désactivées (`extra.symfony.docker: false`) : `compose.yaml` est inchangé et aucun `compose.override.yaml` n'est créé.
- `.env` : `DATABASE_URL` pointe sur MariaDB 11.4 et `MAILER_DSN` sur `smtp://mailer:1025`. `APP_SECRET` est vide dans `.env` ; le secret généré est déplacé dans `.env.local`, et `.env.dev` (commitable) est supprimé.
- `declare(strict_types=1);` ajouté dans `src/Kernel.php`, `public/index.php`, `bin/console`, `bin/phpunit`, `tests/bootstrap.php`, `config/bundles.php`, `config/preload.php` et `importmap.php`. `composer.json` exige `php >=8.5`.
- `.gitignore` :
  - règles Symfony ajoutées (`/config/secrets/prod/prod.decrypt.private.php`, `/assets/vendor/`), toutes les règles existantes conservées ;
  - `.claude/settings.local.json` ajouté (à la demande de l'utilisateur).
- `CLAUDE.md` §2.2 : exception `strict_types` pour les fichiers régénérés par Symfony (`config/reference.php`).
- `PLAN.md` : étape 2 cochée.

## Raison

Étape 2 de `PLAN.md` : poser le squelette Symfony dans la stack Docker existante, conforme aux règles de `CLAUDE.md`, sans écraser le dépôt.

## Vérification

`verificateur` (2e passage) : **OK**, à l'exception de `config/reference.php`, désormais exempté.
- `lint:container`, `lint:twig` et `lint:yaml` (24 fichiers) : OK.
- PHPUnit 13.4.8 : « No tests executed », attendu à ce stade.
- `about` : Symfony 7.4.25, PHP 8.5.13. `dbal:run-sql "SELECT 1"` : OK.
- `composer validate` : OK.
- `http://nginx/` : page « Welcome to Symfony », en 404 (normal en dev sans route).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions » et « Points ouverts ».

## Message de commit proposé

```
feat: générer le squelette Symfony 7.4 LTS (webapp) avec connexion MariaDB et Mailpit
```
