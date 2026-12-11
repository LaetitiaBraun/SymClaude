# Étape 14, lot 5 — Pages légales par langue et détection de la langue

- **Date** : 2026-12-10 11:46
- **Branche** : feature/14/traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, contrôle du format des journaux nginx (pas d'`Accept-Language`), corrections de la documentation (relecture de l'anglais « prévue », noms de notes), plan, fiche et point de reprise |
| dev-symfony | sonnet | pages légales en/ja, cookie `langue`, redirection de l'accueil, mention japonaise, tests ; suite verte |
| redacteur-docs | haiku | `overview.md` (§ 6.8 Internationalisation), `database-schema.md`, `github-actions.md`, `README.md` |
| verificateur | haiku | verdict OK : 876 tests verts |
| dev-symfony | sonnet | cookie `langue` décisif (choix de l'utilisatrice, 2026-12-10) : `en`/`ja` redirigent `/`, `fr` reste ; tests, pages données personnelles (3 langues), `overview.md`, commentaire de `langue_controller.js` |
| architecte | opus | ADR 0010 amendée (amendements 7 à 13 : `OrderStatus` conforme, cookie décisif, colonne des traductions manquantes, noms de notes, mention japonaise, en-tête des tests, domaines contrôlés en CI) |
| auditeur-securite | opus | aucune faille critique, haute ou moyenne ; défaut Turbo (préchargement du lien « FR » qui affichait `/en/`), B1 (retour au français sans JavaScript ou par clic du milieu), B2 (cookie fixable par un sous-domaine voisin ou avant HSTS), 2 infos |
| dev-symfony | sonnet | `data-turbo="false"` et `data-turbo-prefetch="false"` sur chaque lien du sélecteur (un ancêtre ne suffit pas dans la version installée), test |
| verificateur | haiku | verdict OK : **880 tests verts** |
| session principale | opus (Opus 5.5) | contrôles de traduction ajoutés à `.claude/agents/verificateur.md` (accord de l'utilisatrice) |
| architecte | opus | ADR 0010, amendement 14 : risques B1 et B2 acceptés par l'utilisatrice, correctif Turbo, contrôles de `verificateur` |

**Échecs et reprises** : `dev-symfony` a constaté que `Request::create()` envoie `Accept-Language: en-us,en;q=0.5` : tous les tests sur `/` étaient redirigés vers `/en/` ; `HTTP_ACCEPT_LANGUAGE => 'fr'` ajouté dans 9 fichiers de tests (aucun code de production adapté). `BandeauEtNonIndexationTest` corrigé puis relancé. `redacteur-docs` affirmait l'anglais « relu par l'éditrice » et les noms de notes « à définir » : corrigé par la session principale.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0010-internationalisation.md` — modifié

- `README.md` — modifié
- `assets/styles/app.css` — modifié
- `docs/architecture/database-schema.md` — modifié
- `docs/architecture/overview.md` — modifié
- `docs/devops/github-actions.md` — modifié
- `src/Controller/LegalController.php` — modifié
- `templates/_langues.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/legal/donnees_personnelles.html.twig` → `templates/legal/donnees_personnelles.fr.html.twig` — renommé et modifié
- `templates/legal/mentions_legales.html.twig` → `templates/legal/mentions_legales.fr.html.twig` — renommé
- `tests/Architecture/AucunTexteEnDurTest.php` — modifié
- `tests/Functional/Cart/PanierFonctionnelTest.php` — modifié
- `tests/Functional/CatalogueControllerTest.php` — modifié
- `tests/Functional/Demo/BandeauEtNonIndexationTest.php` — modifié
- `tests/Functional/Langue/ComplementsDeLangueTest.php` — modifié
- `tests/Functional/Langue/ContenuTraduitTest.php` — modifié
- `tests/Functional/Langue/SocleDeLangueTest.php` — modifié
- `tests/Functional/Langue/TraductionsAnglaisJaponaisTest.php` — modifié
- `tests/Functional/Legal/PagesLegalesTest.php` — modifié
- `tests/Functional/Securite/PolitiqueSecuriteContenuTest.php` — modifié
- `translations/messages+intl-icu.en.yaml` — modifié
- `translations/messages+intl-icu.fr.yaml` — modifié
- `translations/messages+intl-icu.ja.yaml` — modifié
- `assets/controllers/langue_controller.js` — créé
- `documentation-dev/2026-12-10_11-46_Etape-14-lot-5-pages-legales-et-detection.md` — créé
- `src/EventSubscriber/RedirectionAccueilSubscriber.php` — créé
- `templates/legal/donnees_personnelles.en.html.twig` — créé
- `templates/legal/donnees_personnelles.ja.html.twig` — créé
- `templates/legal/mentions_legales.en.html.twig` — créé
- `templates/legal/mentions_legales.ja.html.twig` — créé
- `tests/Architecture/PagesLegalesParLangueTest.php` — créé
- `tests/Functional/Langue/DetectionDeLangueTest.php` — créé
- `PLAN.md` — modifié
- `.claude/agents/verificateur.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-10_11-46_Etape-14-lot-5-pages-legales-et-detection.md` — créé

## Résumé des changements

- **Pages légales** : `LegalController` rend `legal/<page>.<langue>.html.twig` ; versions en et ja intégrales, avec en tête « seule la version française fait foi » et un lien vers la page française ; en ja, « traduction non relue par un locuteur natif ». `legal/` reste exclu d'`AucunTexteEnDurTest`, remplacé par `PagesLegalesParLangueTest` (3 langues × 2 pages, mêmes variables, avertissement).
- **Données personnelles** (trois langues) : ligne du cookie `langue` et paragraphe sur `Accept-Language` (lu pour choisir la langue de l'accueil, non conservé ; vérifié : le `log_format` nginx de production ne l'enregistre pas).
- **Cookie `langue`** (décisif depuis le 2026-12-10 : `en`/`ja` ramènent `/` dans cette langue, `fr` reste sur `/`, sans cookie valide `Accept-Language` décide) : posé par `langue_controller.js` au clic sur le sélecteur (`Path=/`, 1 an, `SameSite=Lax`, `Secure` en HTTPS, non `HttpOnly`), sans `fetch` ni script en ligne ; Turbo et son préchargement désactivés sur les liens du sélecteur ; valeur validée par `Langue::tryFrom` côté serveur.
- **`RedirectionAccueilSubscriber`** : 302 de `/` vers `/en/` ou `/ja/` selon `Accept-Language` (fr par défaut), seulement pour une requête principale GET/HEAD sans chaîne de requête et sans cookie `langue` valide ; `Vary: Accept-Language, Cookie`.
- **Pied de page `/ja/`** : mention du japonais non relu (clé `pied.japonais_non_relu` dans les trois catalogues).
- **Documentation** : étape 14 « En place » dans `overview.md`, schéma et migration dans `database-schema.md`, lints de traduction dans `github-actions.md`, section « Langues du site » et consignes de test dans `README.md`.

## Raison

Lot 5 de l'ADR 0010, dernier lot de l'étape 14 : pages légales lisibles dans chaque langue sans perdre la valeur juridique du français, et arrivée dans la bonne langue sans session ni pistage.

## Vérification

`verificateur` : **OK** — lint conteneur, Twig (46), YAML (44), `lint:translations` ; PHPStan sans erreur (212 fichiers) ; PHP-CS-Fixer 0 fichier sur 217 ; PHPUnit **876 tests verts** (161 + 410 + 305, fichier racine de `tests/Functional` compris) ; aucun `fetch(` ni script en ligne. Après les corrections (cookie décisif, Turbo), nouveau passage : **OK, 880 tests verts** (161 + 410 + 309), `debug:translation --only-missing` vide pour en et ja (`messages`, `emails`). Audit : risques B1 et B2 acceptés par l'utilisatrice (ADR 0010, amendement 14). Modifications postérieures à la vérification : Markdown seul (ADR, définition de `verificateur`). Non vérifié : rendu dans un navigateur, relecture juridique des ajouts.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire » ; `PLAN.md` : lots 2 à 5 cochés.

## Message de commit proposé

```
feat: pages légales par langue, cookie langue qui décide de la langue de l'accueil, redirection de l'accueil selon Accept-Language, mention du japonais non relu, Turbo désactivé sur le sélecteur, ADR 0010 amendée, documentation de l'étape 14 (lot 5)
```
