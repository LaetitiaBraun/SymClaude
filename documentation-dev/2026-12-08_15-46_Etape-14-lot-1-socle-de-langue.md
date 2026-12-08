# Étape 14, lot 1 — Socle de langue (fr, en, ja)

- **Date** : 2026-12-08 15:46
- **Branche** : feature/14/traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, relecture de `access_control`, contre-épreuve du garde-fou B2, PHPDoc de `LangueExtension`, fiche et point de reprise |
| dev-symfony | sonnet | socle de langue : routes localisées, `Langue`, sélecteur, `hreflang`, `access_control`, locale des 404 ; 55 tests ; 679 tests verts |
| testeur | sonnet | 26 cas complémentaires (erreurs sans debug, limiteur de paiement, contournements d'accès, `hreflang` privés, Live sous préfixe) ; 705 tests verts, aucun bug |
| auditeur-securite | opus | audit en parallèle : aucune faille critique, haute ou moyenne ; 3 basses (B1 à B3), 4 informations |
| dev-symfony | sonnet | corrections B1, B2, B3 ; 707 tests verts |
| architecte | opus | ADR 0010 amendée (`_route` canonique, liste blanche, `hreflang` privés, garde-fou `access_control`) ; mémoire et plan corrigés |
| verificateur | haiku | verdict OK |

**Échecs et reprises** : écart de conception constaté par `dev-symfony` — l'attribut `_canonical_route` prévu par l'ADR n'existe pas en Symfony 7.4 (`_route` porte déjà le nom canonique) ; ADR amendée par `architecte`, aucun changement de code nécessaire pour `LimitesDeDemoSubscriber`.

## Fichier(s) modifié(s)

- `config/routes.yaml` — modifié
- `config/routes/ux_live_component.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `src/Enum/Langue.php` — créé
- `src/Twig/LangueExtension.php` — créé
- `src/EventSubscriber/LocaleDesErreursSubscriber.php` — créé
- `templates/_langues.html.twig` — créé
- `templates/base.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Architecture/RegleLangueTest.php` — créé
- `tests/Functional/Langue/SocleDeLangueTest.php` — créé
- `tests/Functional/Langue/ComplementsDeLangueTest.php` — créé
- `tests/Unit/Twig/LangueExtensionTest.php` — créé
- `docs/architecture/decisions/0010-internationalisation.md` — modifié
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-08_15-46_Etape-14-lot-1-socle-de-langue.md` — créé

## Résumé des changements

- `enabled_locales: [fr, en, ja]`, repli sur `fr`, en-tête `Content-Language` ; enum `App\Enum\Langue` vérifiée contre la configuration.
- Routes localisées par préfixe (`''`, `/en`, `/ja`), segments français ; `/admin` et `/csp-rapport` exclus ; composants Live sous `/_components`, `/en/_components`, `/ja/_components`.
- `access_control` : une règle par zone (`compte`, `commande`, `paiement`) couvrant les trois préfixes ; garde-fou `RegleLangueTest` qui parcourt le routeur (contre-épreuve faite : sans `ja` sur `paiement`, le test échoue en nommant `app_paiement.ja`).
- `<html lang>` dynamique, sélecteur `FR · EN · 日本語` dans l'en-tête, `hreflang` absolus (`x-default` = fr) sur les pages publiques seulement ; liens de langue limités au paramètre `page` (B1), repli vers l'accueil si l'URL générée est vide (B3).
- Locale des 404 sans route déduite du premier segment (`LocaleDesErreursSubscriber`).
- Textes encore tous en français (extraction au lot 2).

## Raison

Lot 1 de l'ADR 0010 : poser le choix de la langue sans changer les adresses françaises, le contrôle d'accès ni les limites de la démo.

## Vérification

`verificateur` : **OK** — lint conteneur, Twig, YAML ; PHPStan niveau 6 sans erreur ; PHP-CS-Fixer 0 fichier ; PHPUnit 707 tests verts (152 + 319 + 219 + 17). Après la vérification, seul le PHPDoc de `LangueExtension` a changé (commentaire ; `composer cs` relancé : 0 fichier). Non vérifié : rendu du sélecteur et CSP dans un navigateur.

## Mémoire

`.claude/MEMORY.md` : « Décisions » (entrée Internationalisation corrigée par `architecte`), « Point de reprise » et « À faire » (session principale).

## Message de commit proposé

```
feat: socle de langue (routes localisées fr/en/ja, sélecteur, hreflang, access_control par préfixe, locale des 404), corrections de l'audit et ADR 0010 amendée
```
