# Étape 13 : préparation de la préproduction sans VPS (ADR 0009, A1 à A10)

- **Date** : 2026-12-07 10:31
- **Branche** : feature/12/qualité-sécurité (aucune branche de préproduction créée ; suggestion : `feature/13/preproduction` avant le commit)

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration ; ADR 0009 soumise et acceptée (choix de l'utilisatrice) ; lecture des rapports CSP de dev ; reconstruction de la stack de dev sur la cible `dev` ; suite rejouée par blocs ; question du quota (M2) à l'utilisatrice ; remise du stock horaire dans `scripts/crontab.exemple` ; description de `app:demo:reinitialiser-stock` ; `PLAN.md`, mémoire, fiche |
| dev-symfony | sonnet | A1-A2 : aides de démo déplacées dans `src/Demo`, commandes `app:demo:installer`, `app:demo:reinitialiser-stock`, `app:admin:creer`, `MotDePasseRobuste`, emails asynchrones (`EnvoyeurEmail`), configuration `when@prod` ; tests ciblés OK |
| dev-symfony | sonnet | A3-A4 : limiteurs par compte (10 commandes, 20 paiements par heure, 429), plafond de 2 exemplaires par ligne, bandeau et `noindex`, purge des comptes non confirmés, CSP bloquante (nonce de style pour Turbo), `MasqueJetonsProcessor` ; 309 tests ciblés OK |
| verificateur | haiku | lints, PHPStan, CS OK ; suite interrompue par le délai (483/603, sans échec), ralentie par les constructions d'images en parallèle |
| devops | sonnet | A5-A7 : `Dockerfile` multi-étapes à la racine, `compose.prod.yaml`, `compose.prod-local.yaml`, nginx TLS, `scripts/` (déploiement, sauvegarde, restauration, test de fumée), job CI `image` (GHCR, attestation), Dependabot docker ; pile prod locale testée, deux défauts corrigés |
| auditeur-securite | opus | A8 : 0 critique, 0 haute, 2 moyennes (M1 debug réactivable par `secrets.env`, M2 catalogue épuisable par un compte), 13 basses |
| devops | sonnet | correctifs A8 : env imposé, entrypoint refusant les valeurs de dev, `MARIADB_ROOT_HOST=localhost`, FPM et limites mémoire, worker `-v`, sauvegarde sans jetons, `read_only`, `cap_drop`, montage TLS restreint, BuildKit épinglé, job `image-pr`, déploiement par digest ; pile prod locale, déploiement et restauration rejoués |
| dev-symfony | sonnet | quota de 3 exemplaires payés par compte et par 24 h (choix de l'utilisatrice), colonne `paid_at` et migration, délai HTTP de 5 s (B9) |
| verificateur | haiku | **OK** : lints, PHPStan, CS, `doctrine:schema:validate`, 613 tests en trois blocs |
| redacteur-docs | haiku | A9 : `docs/devops/vps-preprod.md`, `docker-setup.md`, `github-actions.md`, `overview.md`, `database-schema.md`, `README.md` |
| architecte | opus | ADR 0009 § 14 « Amendements du 2026-12-07 » (10 écarts vérifiés dans le code) et décision correspondante de la mémoire |

**Échecs et reprises** : la première suite complète a dépassé le délai de 540 s (constructions d'images en parallèle) ; la session principale l'a rejouée par blocs (603 tests OK), puis de nouveau après la reconstruction de la stack de dev (603 OK), puis `verificateur` après le quota (613 OK). M2 de l'audit tranché par l'utilisatrice (quota par compte), corrigé par `dev-symfony`.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `.dockerignore` — modifié
- `.env` — modifié
- `.env.test` — modifié
- `.github/dependabot.yml` — modifié
- `.github/workflows/ci.yml` — modifié
- `.gitignore` — modifié
- `PLAN.md` — modifié
- `README.md` — modifié
- `assets/styles/app.css` — modifié
- `compose.yaml` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/nelmio_security.yaml` — modifié
- `config/packages/rate_limiter.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `config/services.yaml` — modifié
- `docker/php/Dockerfile` — supprimé
- `docs/architecture/database-schema.md` — modifié
- `docs/architecture/overview.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `docs/devops/github-actions.md` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/DataFixtures/IdentifiantDeDemo.php` — supprimé
- `src/DataFixtures/PianoCamera.php` — supprimé
- `src/DataFixtures/PianoCanvas.php` — supprimé
- `src/DataFixtures/ProductImageGenerator.php` — supprimé
- `src/Dto/NewPasswordData.php` — modifié
- `src/Dto/RegistrationData.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Enum/PaymentOutcome.php` — modifié
- `src/EventSubscriber/OrderPaidSubscriber.php` — modifié
- `src/Repository/UserRepository.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Service/CheckoutService.php` — modifié
- `src/Service/EmailVerifier.php` — modifié
- `src/Service/OrderConfirmationMailer.php` — modifié
- `src/Service/OrderPaymentService.php` — modifié
- `src/Service/PasswordResetService.php` — modifié
- `src/Service/RegistrationService.php` — modifié
- `src/Story/AppStory.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/Twig/Components/CartLiveComponent.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `tests/Architecture/RegleBackOfficeTest.php` — modifié
- `tests/Architecture/RegleCspTest.php` — modifié
- `tests/Functional/Cart/ComposantsPanierTest.php` — modifié
- `tests/Functional/Securite/PolitiqueSecuriteContenuTest.php` — modifié
- `tests/Integration/AppStoryTest.php` — modifié
- `tests/Integration/InscriptionConcurrenteEtReinitialisationAtomiqueTest.php` — modifié
- `tests/Integration/Service/CartServiceTest.php` — modifié
- `tests/Integration/Service/CheckoutServiceTest.php` — modifié
- `tests/Unit/DataFixtures/IdentifiantDeDemoTest.php` — supprimé
- `tests/Unit/DataFixtures/ProductImageGeneratorTest.php` — supprimé
- `tests/Unit/EventSubscriber/OrderPaidSubscriberTest.php` — modifié
- `tests/Unit/Service/CartServiceEmpreinteTest.php` — modifié
- `tests/Unit/Service/OrderPaymentServiceTest.php` — modifié
- `Dockerfile` — créé
- `assets/vendor/@hotwired/stimulus/stimulus.index.js` — créé
- `assets/vendor/@hotwired/turbo/turbo.index.js` — créé
- `assets/vendor/installed.php` — créé
- `compose.prod-local.yaml` — créé
- `compose.prod.yaml` — créé
- `deploiement.env.exemple` — créé
- `docker/nginx/prod/default.conf.template` — créé
- `docker/nginx/prod/en-tetes.inc.template` — créé
- `docker/nginx/prod/fastcgi-symfony.inc` — créé
- `docker/php/conf.d/prod.ini` — créé
- `docker/php/entrypoint-prod.sh` — créé
- `docker/php/fpm/zz-prod.conf` — créé
- `docs/architecture/decisions/0009-preproduction-sur-vps.md` — créé
- `docs/devops/vps-preprod.md` — créé
- `documentation-dev/2026-12-07_10-31_Etape-13-preparation-preproduction.md` — créé
- `migrations/Version20261207091341.php` — créé
- `restic.env.exemple` — créé
- `scripts/crontab.exemple` — créé
- `scripts/deployer.sh` — créé
- `scripts/lib.sh` — créé
- `scripts/prod-local.sh` — créé
- `scripts/restaurer.sh` — créé
- `scripts/sauvegarder.sh` — créé
- `scripts/test-fumee.sh` — créé
- `secrets-db.env.exemple` — créé
- `secrets.env.exemple` — créé
- `src/Command/CreerAdminCommand.php` — créé
- `src/Command/InstallerDemoCommand.php` — créé
- `src/Command/PurgerComptesNonConfirmesCommand.php` — créé
- `src/Command/ReinitialiserStockDemoCommand.php` — créé
- `src/Demo/CatalogueDeDemo.php` — créé
- `src/Demo/IdentifiantDeDemo.php` — créé
- `src/Demo/InstallateurDeDemo.php` — créé
- `src/Demo/PianoCamera.php` — créé
- `src/Demo/PianoCanvas.php` — créé
- `src/Demo/PianoDeDemo.php` — créé
- `src/Demo/ProductImageGenerator.php` — créé
- `src/Demo/ReinitialisationStockDeDemo.php` — créé
- `src/Demo/ResultatInstallationDeDemo.php` — créé
- `src/EventSubscriber/LimitesDeDemoSubscriber.php` — créé
- `src/EventSubscriber/NonIndexationDemoSubscriber.php` — créé
- `src/Exception/CreationAdministrateurException.php` — créé
- `src/Exception/QuotaDemoDepasseException.php` — créé
- `src/Log/MasqueJetonsProcessor.php` — créé
- `src/Service/Admin/CreationAdministrateur.php` — créé
- `src/Service/EnvoyeurEmail.php` — créé
- `src/Service/PurgeComptesNonConfirmes.php` — créé
- `src/Service/QuotaDemoService.php` — créé
- `src/Validator/MotDePasseRobuste.php` — créé
- `templates/bundles/TwigBundle/Exception/error429.html.twig` — créé
- `tests/Architecture/RegleDemoTest.php` — créé
- `tests/Functional/Demo/BandeauEtNonIndexationTest.php` — créé
- `tests/Functional/Demo/LimitesDeDemoTest.php` — créé
- `tests/Integration/Command/CommandesDeDemoTest.php` — créé
- `tests/Integration/Command/CreerAdminCommandTest.php` — créé
- `tests/Integration/Command/PurgerComptesNonConfirmesCommandTest.php` — créé
- `tests/Integration/Mailer/EmailsAsynchronesTest.php` — créé
- `tests/Integration/Paiement/QuotaDemoTest.php` — créé
- `tests/Unit/Demo/IdentifiantDeDemoTest.php` — créé
- `tests/Unit/Demo/ProductImageGeneratorTest.php` — créé
- `tests/Unit/EventSubscriber/NonIndexationDemoSubscriberTest.php` — créé
- `tests/Unit/Log/MasqueJetonsProcessorTest.php` — créé
- `tests/Unit/Validator/MotDePasseRobusteTest.php` — créé

## Résumé des changements

- **Démo et administration** : `src/Demo` (catalogue de 12 pianos, images 3D, identifiants stables) hors des fixtures ; `app:demo:installer`, `app:demo:reinitialiser-stock`, `app:admin:creer <email> [--aleatoire]`, `app:comptes:purger-non-confirmes [--jours=7] [--dry-run]` ; mot de passe robuste (12 caractères, force, `NotCompromisedPassword` avec délai de 5 s).
- **Emails asynchrones** : corps rendu avant la mise en file (`EnvoyeurEmail`), worker Messenger en production.
- **Limites de la démo** : 10 validations et 20 paiements par heure et par compte (429), 2 exemplaires par ligne, quota de 3 exemplaires payés par compte et par 24 h glissantes (`paid_at`, vérifié à la validation et au `pay` sous verrou), stock remis toutes les heures, bandeau et `noindex` (`DEMO_BANDEAU`).
- **Sécurité** : CSP bloquante (nonce de style pour la barre de progression de Turbo, seule violation relevée), jetons masqués dans les journaux.
- **Image et pile de production** : `Dockerfile` multi-étapes (cible `dev` pour la stack de dev, `prod` sans outils de dev, `nginx-prod`), images épinglées par digest, `compose.prod.yaml` durci (`read_only`, `cap_drop`, limites mémoire, réseau des données interne, env imposé), nginx TLS avec HSTS, `Permissions-Policy`, COOP, `noindex`, journaux sans chaîne de requête ; pile `compose.prod-local.yaml` pour l'essai local.
- **Exploitation** : `scripts/deployer.sh` (sauvegarde, pull par digest, migrations, bascule, contrôle prod/debug, test de fumée), `sauvegarder.sh` (restic, sans les messages Messenger), `restaurer.sh`, `test-fumee.sh`, `prod-local.sh`, `crontab.exemple`, modèles de secrets.
- **CI** : job `image-pr` (construction et contrôle de l'image sur chaque pull request) et job `image` (publication GHCR par SHA avec attestation, après fusion dans `main`) ; Dependabot docker.
- **Documentation** : guide `docs/devops/vps-preprod.md`, ADR 0009 amendée, plan et documents d'architecture à jour.
- `assets/vendor/` désormais versionné (nécessaire à l'image de production).

## Raison

Étape 13 de `PLAN.md` : préparer tout ce qui ne dépend pas du serveur (pas encore de VPS ni de domaine), selon l'ADR 0009 acceptée par l'utilisatrice le 2026-12-04, et corriger les reports des audits de l'étape 12 et A8.

## Vérification

`verificateur` : **OK** — lints, PHPStan, PHP-CS-Fixer, `doctrine:schema:validate`, 613 tests en trois blocs (une notice PHPUnit déjà présente, non localisée). Pile de production testée en local par `devops` (test de fumée, déploiement à blanc, sauvegarde et restauration). Non vérifié : jobs d'image sur GitHub, pull GHCR réel, restic, `read_only` sous charge, VPS.

**Restent** : mentions légales et page des données personnelles (nom de l'éditrice à demander), contrôle de la CSP dans le navigateur (un `style` en dur du widget Vich d'EasyAdmin est bloqué, effet cosmétique), choix d'A3 appliqués par défaut à confirmer (bandeau aussi en dev et test, 429, aucune exemption pour les administrateurs, commande laissée en attente si le quota est dépassé au paiement).

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, prochaine étape, choix d'A3 à confirmer, durée de la suite, décision « Préproduction sur VPS » (amendements, par `architecte`).

## Message de commit proposé

```
feat: préparation de la préproduction (ADR 0009) : commandes de démo et d'administration, emails asynchrones, limites et quota de la démo, CSP bloquante, image Docker multi-étapes, pile compose de production durcie, scripts de déploiement et de sauvegarde, publication GHCR par la CI et guide de préproduction
```
