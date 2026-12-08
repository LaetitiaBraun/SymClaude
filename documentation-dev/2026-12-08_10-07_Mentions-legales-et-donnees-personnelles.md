# Mentions légales et page données personnelles

- **Date** : 2026-12-08 10:07
- **Branche** : feature/13/preproduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Recueil des informations de l'éditrice, orchestration, vérification du script de déploiement, correction de 3 erreurs PHPStan et d'une notice PHPUnit, fiche et mémoire |
| dev-symfony | sonnet | Pages, contrôleur, paramètres, variables d'environnement de l'hébergeur, liens ; lints, PHPStan et CS verts |
| testeur | sonnet | `PagesLegalesTest` (11 tests) ; 90 tests de non-régression verts |
| verificateur | haiku | ÉCHEC : 3 erreurs PHPStan dans le nouveau test ; lints, CS et 624 tests verts (1 notice PHPUnit) |

**Échecs et reprises** : PHPStan a signalé 3 erreurs dans `tests/Functional/Legal/PagesLegalesTest.php` (offset `name` inexistant, `assertSame(1, …->count())` au lieu de `assertCount`). La session principale les a corrigées : le test vérifie maintenant que le client ne garde aucun cookie. Ensuite, `composer phpstan` et `composer cs` sont passés au vert, ainsi que `tests/Functional/Legal` (11 tests). La notice PHPUnit existait déjà, dans `CheckoutServiceTest::uneLigneAuDessusDuPlafondDeLaDemoEstRefuseeParLaReverification` (étape 13) : un mock sans attente y a été remplacé par `createStub`. Le bloc 2 a été relancé sans notice, et `CheckoutServiceTest` passe (10 tests).

## Fichier(s) modifié(s)

- `src/Controller/LegalController.php` — créé
- `templates/legal/mentions_legales.html.twig` — créé
- `templates/legal/donnees_personnelles.html.twig` — créé
- `tests/Functional/Legal/PagesLegalesTest.php` — créé
- `config/services.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `.env` — modifié
- `compose.prod.yaml` — modifié
- `deploiement.env.exemple` — modifié
- `docs/devops/vps-preprod.md` — modifié
- `templates/base.html.twig` — modifié
- `templates/registration/inscription.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Integration/Service/CheckoutServiceTest.php` — modifié

## Résumé des changements

- Pages publiques `/mentions-legales` (`app_mentions_legales`) et `/donnees-personnelles` (`app_donnees_personnelles`). Elles suivent le droit belge, désignent l'APD comme autorité de contrôle, et sont accessibles sans connexion et sans session.
- Éditrice : Laetitia Braun, contact laetitia.pianiste@gmail.com. Ces valeurs sont dans les paramètres `app.editrice.*` et exposées en variables globales Twig.
- Hébergeur : variables d'environnement `HEBERGEUR_NOM` et `HEBERGEUR_ADRESSE`, vides par défaut, avec un texte provisoire « en cours de sélection ». Elles sont transmises à php et au worker par `compose.prod.yaml` depuis `deploiement.env`. `scripts/deployer.sh` ne réécrit que `IMAGE_TAG` et `DIGEST_*`, donc ces lignes sont conservées.
- Page données : les durées et les traitements ont été relevés dans le code.
  - Purge des comptes non confirmés à 7 jours, sauf s'ils ont une commande.
  - Lien de réinitialisation valable 1 h.
  - Limiteurs par IP ou par compte.
  - Journaux Docker (10 Mo × 5) et sauvegardes (7 jours en local ; restic : 7 quotidiennes et 4 hebdomadaires).
  - Cookies strictement nécessaires (session, `REMEMBER_ME` 30 jours sur demande, cookie CSRF) et localStorage `theme` et `son` : aucune bannière nécessaire.
  - Contrôle des mots de passe divulgués auprès de haveibeenpwned (préfixe de hachage).
- Liens dans le pied de page, plus une phrase avec lien sur le formulaire d'inscription.

## Raison

L'ADR 0009 exige des mentions légales au nom de l'utilisatrice avant la mise en ligne de la préproduction.

## Vérification

`verificateur` : ÉCHEC (PHPStan seulement). Il a contrôlé les lints, CS et la suite complète : 624 tests verts. Après les corrections de la session principale : PHPStan OK, CS OK, `tests/Functional/Legal` OK (11 tests), bloc `tests/Integration tests/Unit tests/Architecture` OK sans notice (315 tests), `CheckoutServiceTest` OK.

## Mémoire

`.claude/MEMORY.md` : point de reprise, case « Mentions légales » de la liste À faire, correction du point ouvert sur `NotCompromisedPassword` (présent dans `MotDePasseRobuste`, avec `skipOnError`).

## Message de commit proposé

```
feat: pages mentions légales et données personnelles (droit belge, RGPD), hébergeur paramétrable par variables d'environnement, liens dans le pied de page et l'inscription
```
