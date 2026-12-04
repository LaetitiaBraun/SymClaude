# Étape 13 : CI GitHub Actions (workflow, audit, Dependabot)

- **Date** : 2026-12-04 18:37
- **Branche** : feature/12/qualité-sécurité (committé par l'utilisatrice en `8f8083c` sur cette branche, avec `PLAN.md`)

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | choix soumis à l'utilisatrice (CI à chaque push et pull request ; pas encore de VPS), `PLAN.md` coché pour l'étape 12 et détaillé pour l'étape 13, épinglage des actions par SHA de commit (relevés par `git ls-remote`, versions à jour), mémoire, rédaction de la fiche |
| devops | sonnet | `.github/workflows/ci.yml`, `docs/devops/github-actions.md`, badge du README ; commandes de la CI rejouées dans le conteneur (hors PHPUnit) ; migrations sur base vierge `app_ci_test` puis suppression |
| auditeur-securite | opus | relecture de la CI : 0 critique, 1 haute (échec de PHPUnit masqué par `tee` sans `pipefail`), 2 moyennes, 4 basses ; SHA confirmés ; Dependabot et réglages GitHub recommandés |
| devops | sonnet | corrections : `shell: bash` (pipefail), pas d'annulation sur `main`, `composer audit --locked` avant installation, résumé de couverture fiable, `ubuntu-24.04`, MariaDB épinglée par digest, `.github/dependabot.yml`, documentation des réglages GitHub |
| verificateur | haiku | vérification légère (aucun fichier PHP, Twig, config ni JS modifié depuis la suite OK de `e5fb709`, PHPUnit non relancé) : lints, PHPStan, PHP-CS-Fixer, `composer audit --locked`, YAML et cohérence du workflow OK |

**Échecs et reprises** : `devops` n'avait pas pu épingler les actions (versions majeures v4 laissées en `TODO`) ; la session principale a relevé les SHA de commit des dernières versions (checkout v7.0.1, setup-php 2.40.0, cache v6.1.0, upload-artifact v7.0.2), confirmés ensuite par `auditeur-securite`. Faille haute de l'audit corrigée avant tout push.

## Fichier(s) modifié(s)

- `.github/workflows/ci.yml` — créé
- `.github/dependabot.yml` — créé
- `docs/devops/github-actions.md` — créé
- `README.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Workflow `CI`** (job « Qualité, migrations et tests », `ubuntu-24.04`, 25 min max) : déclenché à chaque push, à chaque pull request vers `main` et à la demande ; `permissions: contents: read`, `persist-credentials: false`, aucun secret ; `shell: bash` (pipefail) ; concurrence par référence sans annulation sur `main`. Étapes : setup-php 8.5 (extensions du Dockerfile, couverture pcov), cache Composer, `composer validate --strict`, `composer audit --locked` avant l'installation, `composer install`, lints, `cache:warmup --env=dev` puis PHPStan, PHP-CS-Fixer, `importmap:audit`, base de test MariaDB 11.4 (service épinglé par digest, compte root éphémère) créée, migrée et validée, PHPUnit avec couverture (texte et clover), résumé dans `$GITHUB_STEP_SUMMARY`, artefact `couverture-clover` (7 jours). `MAILER_DSN=null://null`, `PAYMENT_GATEWAY=fake`, `APP_SECRET` de test jetable.
- **Actions épinglées par SHA de commit** avec la version en commentaire ; procédure de mise à jour documentée (SHA du commit, pas de l'objet étiquette).
- **Dependabot** : `github-actions` et `composer` chaque semaine, regroupés, sans montée majeure de `symfony/*`, `cooldown` de 3 jours (syntaxe à confirmer par GitHub).
- **Documentation** `docs/devops/github-actions.md` : fonctionnement, couverture, relance, échecs PHPStan/CS, valeurs jetables à ne jamais réutiliser, points ouverts (intégrité des assets d'importmap pour la préproduction), réglages GitHub à faire par l'utilisatrice. Badge de statut dans le README.
- **Plan** : étape 12 cochée, étape 13 détaillée avec les reports de l'audit de l'étape 12.

## Raison

Étape 13 de `PLAN.md` (CI à chaque push et pull request, migrations testées sur base vierge), choix de l'utilisatrice du 2026-12-04.

## Vérification

`verificateur` : **OK** (vérification légère justifiée : aucun code applicatif modifié depuis la suite complète OK du commit `e5fb709`). La CI n'a encore jamais tourné sur GitHub : premier passage à surveiller (PHP 8.5 et pcov par setup-php, durée, résumé de couverture, syntaxe Dependabot).

## Mémoire

`.claude/MEMORY.md` mis à jour : décision « Étape 13 », Point de reprise.

## Message de commit proposé

```
ci: workflow GitHub Actions (lints, PHPStan, CS, audits, migrations sur base vierge, PHPUnit avec couverture), actions épinglées par SHA, Dependabot et documentation
```
