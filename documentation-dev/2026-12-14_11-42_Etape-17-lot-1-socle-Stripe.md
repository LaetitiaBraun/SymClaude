# Étape 17, lot 1 : socle Stripe et bouton « Payer » en POST

- **Date** : 2026-12-14 11:42
- **Branche** : feature/17/stripe

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Acceptation de l'ADR 0013 transmise, briefs ; version de l'API Stripe relevée sur https://docs.stripe.com/upgrades et corrigée (`2026-11-18.endive` au lieu de `2025-11-17.clover`, choisie de mémoire) ; fiche et mémoire |
| architecte | opus | ADR 0013 acceptée (§ 15 : réponses), ADR 0009 amendée (amendement 11 : `PAYMENT_GATEWAY` lu depuis `deploiement.env`), `PLAN.md`, mémoire (Décisions, À faire) |
| dev-symfony | sonnet | Lot 1 complet avec ses tests (§ 13) et la migration `Version20261214095940` (dev et test) ; tests ciblés verts |
| verificateur | haiku | OK : **1250 tests verts** (103 s + 265 s + 200 s), zéro dépréciation, migrations à jour, aucune vraie clé dans le dépôt, lints, PHPStan, CS, audit |

**Échecs et reprises** : `dev-symfony` a une fois lancé deux suites en parallèle (échec sur `app_test`), puis tout relancé séparément. Pas de passage de `testeur` : les tests du lot 1 prévus au § 13 ont été écrits par `dev-symfony`.

## Fichier(s) modifié(s)

- `src/Payment/Passerelle.php`, `PaiementAutorise.php`, `PasserelleDePaiement.php` — créés
- `src/Payment/Stripe/StripeApi.php`, `SessionCheckout.php`, `ParametresCheckout.php`, `StripePaymentGateway.php` — créés
- `src/Exception/PaiementIndisponibleException.php`, `StripeApiException.php` — créés
- `src/Routing/PasserelleStripe.php`, `src/Service/DemarragePaiementService.php`, `src/Dto/PaiementCommandeData.php`, `src/Controller/CommandePaiementController.php` — créés
- `src/Payment/FakePaymentGateway.php`, `PaymentGatewayInterface.php`, `src/Controller/AccountOrderController.php`, `CheckoutController.php`, `src/EventSubscriber/LimitesDeDemoSubscriber.php`, `src/Entity/Order.php` — modifiés
- `migrations/Version20261214095940.php` — créé
- `config/packages/framework.yaml`, `nelmio_security.yaml`, `rate_limiter.yaml`, `config/services.yaml`, `.env`, `.env.test` — modifiés
- `templates/account/commande.html.twig` — modifié ; `templates/commande/paiement_termine.html.twig` — créé
- `translations/messages+intl-icu.{fr,en,ja}.yaml` — modifiés
- Tests créés : `tests/Unit/Payment/{PasserelleTest,PasserelleDePaiementTest}.php`, `tests/Unit/Payment/Stripe/{ParametresCheckoutTest,StripeApiTest,StripePaymentGatewayTest}.php`, `tests/Unit/Routing/PasserelleStripeTest.php`, `tests/Integration/Paiement/ColonnesPasserelleDeLaCommandeTest.php`, `tests/Functional/Paiement/{DoublureStripeApi,DemarrageDuPaiementTest}.php`, `tests/Architecture/RegleDemarragePaiementTest.php` ; modifiés : `PaiementFactifTest`, `AnnulationParLaClienteTest`
- `docs/architecture/decisions/0013-passerelle-stripe-mode-test.md` — créé ; `0009-preproduction-sur-vps.md` — modifié
- `PLAN.md`, `.claude/MEMORY.md` — modifiés

## Résumé des changements

- Bouton « Payer » : `POST /commande/{id}/payer` (localisé ; `ORDER_PAY` en 404, CSRF à état, quota, limiteur `paiement_demarrage`) ; le détail n'appelle plus la passerelle ; test d'architecture.
- `PasserelleDePaiement` : paiement par la passerelle active (`PAYMENT_GATEWAY`, `fake` par défaut), remboursement par celle de la commande ; liste blanche des redirections (B4 fermé).
- `StripeApi` (client `stripe.client`, `Stripe-Version` épinglé, 5 s / 10 s) : rejoue lui-même (3 essais, même `Idempotency-Key`, réseau/429/5xx) au lieu de `retry_failed` ; clés autres que `sk_test_`/`rk_test_` refusées avant tout appel.
- Session Checkout : capture manuelle, langue de la commande, lignes du snapshot, UUID seule métadonnée, sans email, 1 h.
- Pages `paiement-termine` (affichage seul, Stripe actif) et `paiement-interrompu` ; CSP `form-action` ; colonnes `payment_gateway`, `payment_reference` (unique).
- Tests : doublure statique `DoublureStripeApi` en `when@test` (aucun appel réseau).

## Points à reporter dans l'ADR (amendement, avec le lot 2)

- `Stripe-Version` : `2026-11-18.endive` (relevé le 2026-12-14).
- Pas de `retry_failed` : nouvelles tentatives dans `StripeApi`, seulement avec clé d'idempotence, sans délai entre essais.

## Raison

ADR 0013 acceptée le 2026-12-14 (toutes les recommandations), lot 1.

## Vérification

`verificateur` : **OK** — 1250 tests verts, migrations, schéma, zéro dépréciation, aucune vraie clé, lints, PHPStan, CS, audit.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise ; Décisions et À faire par `architecte`).

## Message de commit proposé

```
feat: Stripe en mode test, lot 1 (ADR 0013 acceptée) : passerelle composite et liste blanche des redirections, bouton « Payer » en POST, session Checkout à capture manuelle, refus des clés live, colonnes payment_gateway et payment_reference, tests
```
