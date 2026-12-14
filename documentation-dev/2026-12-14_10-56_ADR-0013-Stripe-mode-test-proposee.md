# ADR 0013 : passerelle Stripe en mode test (proposée)

- **Date** : 2026-12-14 10:56
- **Branche** : feature/17/stripe

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Brief, lecture du § 14, fiche et mémoire |
| architecte | opus | ADR 0013 rédigée (proposée, 14 décisions au § 14), étape 17 ajoutée à `PLAN.md`, ligne « Décisions » de la mémoire |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0013-passerelle-stripe-mode-test.md` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Recommandations : Stripe Checkout hébergé (seul `form-action` change dans la CSP), `HttpClient` plutôt que le SDK, bouton « Payer » en POST (`app_commande_payer` : aujourd'hui `startPayment()` est appelé à chaque affichage du détail), capture manuelle (autorisation puis capture dans la transaction du `pay`), webhook `symfony/webhook` + `remote-event` avec parseur maison et relecture par l'API, réconciliation à la page de retour, deux colonnes `payment_gateway` et `payment_reference`, passerelle composite avec liste blanche des redirections (ferme B4), remboursement réel, `fake` par défaut partout, clés `live` refusées, Stripe CLI sous un profil Compose, tests sans réseau.
- Quatre lots, audit obligatoire après le lot 2 et court après le lot 4.
- Choix produit laissés ouverts : compte Stripe à créer, Stripe sur la démo publique, mention dans les pages légales.

## Raison

`CLAUDE.md` § 4.4 ; contrat `refund()` de l'ADR 0012 ; point ouvert B4.

## Vérification

Sans objet (documentation).

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise ; ligne « Décisions » par `architecte`).

## Message de commit proposé

```
docs: ADR 0013 passerelle Stripe en mode test (proposée) et étape 17 du plan
```
