# Étape 12 : couverture des parties critiques, audit de sécurité et corrections, CSP en Report-Only, documentation

- **Date** : 2026-12-04 14:04
- **Branche** : feature/12/qualité-sécurité

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, décisions soumises à l'utilisatrice (PHPStan + PHP-CS-Fixer, inscription neutre, ADR 0008, pcov), mise à jour de la mémoire, correction de deux commentaires obsolètes, rédaction de la fiche |
| testeur | sonnet | analyse manuelle de la couverture (pas de pilote à ce moment-là) ; 9 tests ajoutés (paiement : dernière unité disputée, borne de stock, second paiement, rollback total, transition interdite, échec d'email, contexte sans effets, passerelle factice) ; aucun bogue révélé |
| auditeur-securite | opus | audit complet en lecture seule : 0 critique, 2 hautes (H1 IP et schéma derrière proxy, H2 préproduction non verrouillée), 4 moyennes (énumération illimitée à l'inscription, ports de dev sur 0.0.0.0, CSP/HSTS absentes, php.ini de prod absent), 7 basses ; `composer audit` et `importmap:audit` sans vulnérabilité |
| dev-symfony | sonnet | inscription à réponse neutre + email au titulaire + limiteur `inscription_tentatives` ; garde des fixtures hors dev/test ; `trusted_proxies` configurable ; tests ciblés OK |
| architecte | opus | ADR 0008 « CSP par nonce » (proposée, puis acceptée par l'utilisatrice telle quelle) |
| devops | sonnet | ports nginx, phpMyAdmin et Mailpit liés à `127.0.0.1` ; vérification Windows et WSL (200) |
| devops | sonnet | pcov 1.0.12 dans l'image php de dev (désactivé par défaut) ; mesure de démonstration sur `tests/Unit` |
| dev-symfony | sonnet | CSP en Report-Only selon l'ADR 0008 (nelmio/security-bundle, nonces, polyfill désactivé, script du thème en fichier, CSS en `<link>`, clavier par CSSOM, route `/csp-rapport`) ; 20 tests ciblés OK |
| redacteur-docs | haiku | `overview.md`, `docker-setup.md`, `README.md` à jour |
| verificateur | haiku | lints OK, `importmap:audit`, `composer audit`, `composer validate` OK, suite complète 554 tests, 3266 assertions OK (6 min 20) ; réserve : `config/bundles.php` sans `strict_types` |

**Échecs et reprises** : aucun. Une erreur 500 transitoire du redirecteur de ports de Docker Desktop lors de la recréation de phpMyAdmin a été résolue en relançant `up -d`. Réserve `strict_types` sur `config/bundles.php` : fichier réécrit par Flex et déjà sans `declare` avant l'étape, exception à faire trancher par l'utilisatrice.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `.env` — modifié
- `README.md` — modifié
- `assets/app.js` — modifié
- `assets/controllers.json` — modifié
- `assets/controllers/clavier_controller.js` — modifié
- `assets/controllers/piano_son_controller.js` — modifié
- `assets/styles/app.css` — modifié
- `compose.yaml` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/bundles.php` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/monolog.yaml` — modifié
- `config/packages/nelmio_security.yaml` — créé
- `config/packages/rate_limiter.yaml` — modifié
- `config/reference.php` — modifié (régénéré)
- `docker/php/Dockerfile` — modifié
- `docker/php/conf.d/pcov.ini` — créé
- `docs/architecture/decisions/0008-politique-securite-contenu-csp.md` — créé
- `docs/architecture/overview.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `public/js/theme-init.js` — créé
- `src/Controller/RapportCspController.php` — créé
- `src/Controller/Security/RegistrationController.php` — modifié
- `src/Csp/AssainisseurRapportCsp.php` — créé
- `src/DataFixtures/AppFixtures.php` — modifié
- `src/DataFixtures/GardeEnvironnement.php` — créé
- `src/Dto/RegistrationData.php` — modifié
- `src/Service/RegistrationService.php` — modifié
- `src/Story/AppStory.php` — modifié
- `symfony.lock` — modifié
- `templates/base.html.twig` — modifié
- `templates/catalogue/_clavier.html.twig` — modifié
- `templates/catalogue/_image.html.twig` — modifié
- `templates/emails/inscription_adresse_existante.html.twig` — créé
- `templates/emails/inscription_adresse_existante.txt.twig` — créé
- `tests/Architecture/RegleCspTest.php` — créé
- `tests/Functional/Security/InscriptionTest.php` — modifié
- `tests/Functional/Security/LimitationInscriptionTest.php` — modifié
- `tests/Functional/Securite/PolitiqueSecuriteContenuTest.php` — créé
- `tests/Functional/Securite/RapportCspTest.php` — créé
- `tests/Integration/InscriptionConcurrenteEtReinitialisationAtomiqueTest.php` — modifié
- `tests/Integration/Paiement/EffetsDuPaiementTest.php` — créé
- `tests/Unit/Csp/AssainisseurRapportCspTest.php` — créé
- `tests/Unit/DataFixtures/GardeEnvironnementTest.php` — créé
- `tests/Unit/EventSubscriber/OrderPaidSubscriberTest.php` — créé
- `tests/Unit/Payment/FakePaymentGatewayTest.php` — créé

## Résumé des changements

- **Couverture** : 9 tests sur les risques argent et stock (dernière unité disputée sans survente, stock exactement égal, second paiement sans double décrément, rollback total si une ligne est en rupture, transition interdite sans effet, échec d'email journalisé sans annuler le paiement, `SANS_EFFETS`, passerelle factice). Vraie concurrence multi-processus non simulable (assumé).
- **Inscription (B1/M1)** : plus d'`UniqueEntity` sur le DTO ; limiteur `inscription_tentatives` (20/h par IP) consommé à chaque POST avant validation, `inscription` (5/h) sur les créations valides ; réponse identique adresse libre ou prise (redirection vers `/connexion`, flash neutre) ; adresse prise : aucun compte créé, email informatif au titulaire, hachage factice pour égaliser le temps ; course traitée comme une adresse prise.
- **Fixtures (H2)** : `GardeEnvironnement` refuse `AppFixtures`/`AppStory` hors `dev` et `test`.
- **Proxies (H1, préparation)** : `trusted_proxies: '%env(TRUSTED_PROXIES)%'` et en-têtes `X-Forwarded-*` ; `TRUSTED_PROXIES=` vide en dev.
- **Ports (M2)** : nginx, phpMyAdmin et Mailpit liés à `127.0.0.1`.
- **pcov** : installé dans l'image php de dev, désactivé par défaut (`php -d pcov.enabled=1 bin/phpunit --coverage-text`).
- **CSP (M3, ADR 0008)** : `Content-Security-Policy-Report-Only` par nonce via nelmio/security-bundle (`default-src 'none'`, `script-src`/`style-src` `'self'` + nonce, pas de `style-src-attr`, `report-uri /csp-rapport`) ; `importmap_polyfill: false` (plus de script tiers `ga.jspm.io`) ; script anti-flash dans `public/js/theme-init.js` ; CSS en `<link>` (plus d'import CSS en JS, `live.min.css` sans autoimport) ; clavier en `data-pos` + `style.setProperty` ; emplacements sans photo par classes ; `RapportCspController` (204, 413 au-delà de 8 Kio, au-delà de 30/min/IP : 204 sans journaliser) et `AssainisseurRapportCsp` (chemin sans requête, jamais `script-sample` ni IP), canal Monolog `csp` (`var/log/csp.log` en dev). En dev, la barre de débogage ajoute `'unsafe-inline'` à l'en-tête réel.
- **Documentation** : `overview.md` (son, clavier, images 3D, inscription neutre, garde, proxies, CSP, identité visuelle révisée), `docker-setup.md` (ports, pcov, proxies, journal CSP, dépannage), `README.md`.

## Raison

Étape 12 de `PLAN.md` (qualité, sécurité et documentation) avant la CI et la préproduction ; décisions de l'utilisatrice du 2026-12-04 (inscription neutre, ADR 0008, pcov, PHPStan + PHP-CS-Fixer — ces derniers dans un lot suivant).

## Vérification

`verificateur` : **OK**. Lints, `importmap:audit`, `composer audit`, `composer validate`, suite complète 554 tests, 3266 assertions (6 min 20). Réserve : `config/bundles.php` sans `strict_types` (fichier géré par Flex, à exempter ou à corriger). Le comportement CSP dans le navigateur (aucune violation attendue sur le site public, violations du back-office à relever) reste à contrôler par l'utilisatrice.

## Mémoire

`.claude/MEMORY.md` mis à jour : décisions (PHPStan + PHP-CS-Fixer, ADR 0008 acceptée), points ouverts (B1 et routes `_ea_ui_kit` clos, `NotCompromisedPassword` corrigé, reports de l'audit pour l'étape 13, pcov), Point de reprise.

## Message de commit proposé

```
fix: sécurité de l'étape 12 (inscription à réponse neutre et limitée, garde des fixtures, proxies configurables, ports de dev sur 127.0.0.1, CSP en Report-Only par nonce, ADR 0008), pcov, tests du paiement et documentation
```
