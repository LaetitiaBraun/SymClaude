# Étape 16, lot 1 : données d'expédition, remboursement par la passerelle et motif d'annulation

- **Date** : 2026-12-13 10:36
- **Branche** : feature/16/expedition

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, mémoire (décision ADR 0012, « À faire », point ouvert de l'expiration), fiche |
| architecte | opus | Acceptation de l'ADR 0012 enregistrée (statut, note), renvois dans les ADR 0006 et 0007, étape 16 dans `PLAN.md` |
| dev-symfony | sonnet | Lot 1 ; point technique vérifié : le contexte modifié pendant `transition` atteint `setMarking()` (pas de repli) ; 303 tests unitaires et d'architecture verts, PHPStan et CS propres |
| migrations | sonnet | `Version20261213091552` (7 colonnes nullables, index unique du numéro de suivi), appliquée en dev et en test, `down`/`up` testés, `schema:validate` OK |
| testeur | sonnet | 2 tests de `ContexteDeTransitionTest` corrigés (commande sans ligne), tests du lot 1 (unitaires, intégration, back-office) ; aucun bug de production |
| verificateur | haiku | OK sur le fond : **1049 tests verts** (98 s + 234 s + 157 s), lints, `schema:validate`, migrations à jour, audit, PHPStan, CS. Verdict écrit « ÉCHEC » pour une suite `tests/Functional` lancée par erreur puis arrêtée avant le bloc 3 (relancé seul ensuite) : résultat retenu par la session principale |

**Échecs et reprises** : 2 tests du point technique en erreur (fabrique sans ligne de commande) → corrigés par `testeur`. Lancement accidentel d'une suite par `verificateur`, arrêtée, sans effet sur les résultats.

## Fichier(s) modifié(s)

- `src/Enum/Transporteur.php` — créé
- `src/Enum/MotifAnnulation.php` — créé
- `src/Enum/RefundOutcome.php` — créé
- `src/Exception/RemboursementRefuseException.php` — créé
- `src/Payment/Remboursement.php` — créé
- `src/Payment/PaymentGatewayInterface.php` — modifié
- `src/Payment/FakePaymentGateway.php` — modifié
- `src/Workflow/DonneesExpedition.php` — créé
- `src/Workflow/OrderContext.php` — modifié
- `src/Workflow/OrderTransitioner.php` — modifié
- `src/Expedition/GenerateurNumeroSuivi.php` — créé
- `src/Expedition/NumeroSuiviAleatoire.php` — créé
- `src/EventSubscriber/OrderShippedSubscriber.php` — créé
- `src/EventSubscriber/OrderRefundGatewaySubscriber.php` — créé
- `src/Service/OrderRefundService.php` — créé
- `src/Service/OrderPaymentService.php` — modifié
- `src/Service/Admin/ApercuRemboursement.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Factory/OrderFactory.php` — modifié
- `templates/admin/field/transporteur.html.twig` — créé
- `templates/admin/field/motif_annulation.html.twig` — créé
- `translations/messages+intl-icu.fr.yaml` — modifié
- `translations/messages+intl-icu.en.yaml` — modifié
- `translations/messages+intl-icu.ja.yaml` — modifié
- `migrations/Version20261213091552.php` — créé
- `tests/Integration/Workflow/ContexteDeTransitionTest.php` — créé
- `tests/Integration/Workflow/ExpeditionEtAnnulationTest.php` — créé
- `tests/Integration/Workflow/TransitionsOrderProcessTest.php` — modifié
- `tests/Integration/Paiement/OrderRefundServiceTest.php` — créé
- `tests/Integration/Paiement/EffetsDuPaiementTest.php` — modifié
- `tests/Unit/Expedition/NumeroSuiviAleatoireTest.php` — créé
- `tests/Unit/Entity/OrderFinDeCycleTest.php` — créé
- `tests/Unit/Enum/LibellesDesEnumsDeCommandeTest.php` — créé
- `tests/Unit/Payment/FakePaymentGatewayTest.php` — modifié
- `tests/Unit/Security/OrderVoterPaiementTest.php` — modifié
- `tests/Architecture/ClesDeTraductionFrancaisesTest.php` — modifié
- `tests/Functional/Paiement/PaiementFactifTest.php` — modifié
- `tests/Functional/Admin/CommandesAdministrationTest.php` — modifié
- `docs/architecture/decisions/0012-expedition-simulee-et-remboursement.md` — modifié (acceptée)
- `docs/architecture/decisions/0006-commande-et-workflow-order-process.md` — modifié
- `docs/architecture/decisions/0007-back-office.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- ADR 0012 acceptée (toutes les recommandations, expiration 24 h) ; étape 16 au plan.
- Expédition : transporteur fictif « Transports Pianissimo », numéro `PN-XXXX-XXXX-XXXX` (base 32 de Crockford, 60 bits), date ; posés une seule fois par `setMarking()` depuis le contexte rempli par `OrderShippedSubscriber` (`transition.ship`).
- Remboursement : `PaymentGatewayInterface::refund(Order): Remboursement` (total, idempotent) appelé dans `transition.refund` sous le verrou d'`OrderTransitioner` ; `OrderRefundService` → `RefundOutcome` ; refus : `RemboursementRefuseException`, rien modifié, flash d'erreur en back-office ; `SANS_EFFETS` : passerelle non appelée.
- Annulation : motif obligatoire (`MotifAnnulation` : cliente, administration, rupture de stock, expiration) passé par chaque appelant.
- Back-office : détail de la commande avec expédition, transporteur, numéro, remboursement, motif.
- Migration : 7 colonnes nullables sur `customer_order`, index unique `UNIQ_CUSTOMER_ORDER_TRACKING`.

## Raison

ADR 0012, lot 1.

## Vérification

`verificateur` : **OK** sur le fond — 1049 tests verts, lints, `schema:validate` (dev et test), aucune migration en attente, audit, PHPStan, PHP-CS-Fixer, `strict_types` présent, aucun `setStatus`, aucun `float` de montant.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise).

## Message de commit proposé

```
feat: expédition simulée (transporteur fictif, numéro de suivi), remboursement par la passerelle et motif d'annulation obligatoire, migration, ADR 0012 acceptée et étape 16 au plan (lot 1)
```
