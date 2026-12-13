# ADR 0012 : expédition simulée, remboursement et emails à la cliente (proposée)

- **Date** : 2026-12-13 10:09
- **Branche** : feature/16/expedition

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Cadrage de l'étape 16, brief d'`architecte`, fiche et mémoire ; suivi des PR Dependabot (#22, #29, #30 fusionnées ; #20 remplacée par #30 ; #9, #11, #12 fermées ; #10 PHP 8.6 laissée de côté) |
| architecte | opus | ADR 0012 rédigée, statut « Proposée », 11 décisions au § 13 |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0012-expedition-simulee-et-remboursement.md` — créé
- `config/reference.php` — modifié (régénéré par Symfony après la mise à jour du groupe Symfony, PR #30)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Recommandations : pas d'adresse de livraison ; pas d'état « livrée » (livraison estimée affichée) ; transporteur fictif « Transports Pianissimo » et numéro `PN-XXXX-XXXX-XXXX` posés par `setMarking()` via le contexte du workflow (migration : 7 colonnes nullables sur `customer_order`) ; `PaymentGatewayInterface::refund()` (total, idempotent) dans `transition.refund` sous le verrou d'`OrderTransitioner` ; motif d'annulation obligatoire (`MotifAnnulation`) ; emails `ship`/`refund`/`cancel` dans la langue de la commande (sauf annulation par la cliente) ; annulation par la cliente des seules commandes `pending_payment` ; `app:commandes:expirer` (24 h) et `app:demo:expedier-commandes` (15 min) ; audit court après le lot 3 ; quatre lots.
- Point technique à vérifier d'abord (lot 1) : transmission au marking store du contexte modifié pendant `transition` (test d'intégration, repli décrit).

## Raison

Étape « Plus tard » de `PLAN.md` choisie par l'utilisatrice le 2026-12-13 ; ADR 0007 § 11.2 avait reporté ces emails.

## Vérification

Sans objet (documentation ; `config/reference.php` est un fichier régénéré).

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise).

## Message de commit proposé

```
docs: ADR 0012 expédition simulée, remboursement par la passerelle et emails à la cliente (proposée), config/reference.php régénéré
```
