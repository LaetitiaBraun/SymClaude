# Étape 17, lot 4 : outillage Stripe, préproduction, pages légales, documentation et audit court

- **Date** : 2026-12-14 15:43
- **Branche** : feature/17/stripe

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| devops | sonnet | Stripe CLI (profil `stripe`, image épinglée par digest, `network_mode: service:nginx`), `compose.prod.yaml`, entrypoint, modèles d'env, CI « Valider les fichiers Compose », Dependabot |
| dev-symfony | sonnet | Bandeau et pages légales selon la passerelle (fr, en, ja), `MentionDeStripeTest` |
| session principale | opus | Liens de la politique de Stripe vérifiés (200) ; phrase périmée de l'ADR corrigée |
| auditeur-securite | opus | Audit court : aucune faille critique, haute ou moyenne ; B1 à B4 (pages légales, `stripe-cli`) |
| redacteur-docs | haiku | `docker-setup.md`, `vps-preprod.md`, `github-actions.md`, `overview.md`, `database-schema.md`, `README.md` |
| architecte | opus | ADR 0013 amendée (points 26 à 30), ADR 0009 amendement 12 |
| dev-symfony | sonnet | Correctifs B1 à B4 (décision de l'utilisatrice) ; `App\Legal\UsageDeStripe` ; `stripe-cli` durci |
| architecte | opus | ADR 0013 point 31 (audit court) |
| redacteur-docs | haiku | Documentation des correctifs B1 à B4 |
| verificateur | haiku | **ÉCHEC d'un seul contrôle** : regex en `$` dans `MasqueDonneesPersonnellesProcessor` ; tout le reste OK, **1499 tests verts** (4 blocs : 3 min 56, 12 s, 8 min 22, 8 min 42) |
| session principale | opus | Regex en `\z` dans `MasqueDonneesPersonnellesProcessor` et trois `Assert\Regex` (`ValidationCommandeData`, `CatalogueQuery`, `Category`) ; tests ciblés (576), PHPStan, CS, `lint:container` OK |

**Échecs et reprises** : le contrôle des regex en `$` de `verificateur` ne regardait que `preg_match` ; une recherche plus large a trouvé trois `Assert\Regex` de plus, corrigés. Pas de nouvelle suite complète : changements d'ancre seulement, tests ciblés verts (log, architecture, unitaires, filtre par catégorie, commande, catégories du back-office).

## Fichier(s) modifié(s)

- `compose.yaml`, `compose.prod.yaml`, `docker/php/entrypoint-prod.sh`, `deploiement.env.exemple`, `secrets.env.exemple`, `.github/workflows/ci.yml`, `.github/dependabot.yml` — modifiés
- `src/Legal/UsageDeStripe.php` — créé ; `src/Repository/OrderRepository.php`, `config/packages/twig.yaml`, `templates/base.html.twig`, `templates/legal/{donnees_personnelles,mentions_legales}.{fr,en,ja}.html.twig`, `translations/messages+intl-icu.{fr,en,ja}.yaml` — modifiés
- `src/Log/MasqueDonneesPersonnellesProcessor.php`, `src/Dto/ValidationCommandeData.php`, `src/Dto/CatalogueQuery.php`, `src/Entity/Category.php` — modifiés (`\z`)
- `tests/Functional/Legal/MentionDeStripeTest.php` — créé
- `docs/devops/{docker-setup,vps-preprod,github-actions}.md`, `docs/architecture/{overview,database-schema}.md`, `README.md` — modifiés
- `docs/architecture/decisions/0013-passerelle-stripe-mode-test.md`, `0009-preproduction-sur-vps.md` — modifiés
- `PLAN.md`, `.claude/MEMORY.md` — modifiés

## Résumé des changements

- Stripe CLI : `docker compose --env-file .env.local --profile stripe up -d stripe-cli`, image `stripe/stripe-cli:v1.56.3` par digest, relaie les quatre événements vers `http://localhost/webhook/stripe` (lève le risque du `default_server` 444), utilisateur 65534, lecture seule, tmpfs, clés `sk_test_`/`rk_test_` seulement.
- Préproduction : `PAYMENT_GATEWAY: ${PAYMENT_GATEWAY:-fake}` ; l'entrypoint refuse une passerelle inconnue, et avec `stripe` exige une clé de test et un `whsec_`, sans afficher les valeurs ; CI valide les fichiers Compose.
- Bandeau propre à Stripe (carte 4242) ; pages légales : Stripe sous-traitant, données transmises exactes, identifiants pseudonymes, affichées si Stripe est actif ou si une commande Stripe existe (cache 5 min).
- Documentation complète de l'activation et du parcours en mode test.

## Raison

ADR 0013, lot 4 ; audit court ; décision de l'utilisatrice du 2026-12-14 (B1 à B4 comme recommandé).

## Vérification

`verificateur` : 1499 tests verts et tous les outils OK, sauf la regex de `MasqueDonneesPersonnellesProcessor` ; corrigée avec trois autres par la session principale, tests ciblés (5 + 92 + 571), PHPStan, CS et `lint:container` verts.

## À faire par l'utilisatrice

- Relire les textes légaux (français qui fait foi, anglais), le bandeau ; japonais non relu.
- Parcours manuel en mode test : compte Stripe, clé `sk_test_` dans `.env.local` (jamais dans le dépôt ni dans la conversation), CLI, carte acceptée, refusée, 3-D Secure, remboursement, rupture de stock ; confirmer `payment_status`, les événements et les droits d'une clé `rk_test_`.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, À faire).

## Message de commit proposé

```
feat: Stripe en mode test, lot 4 (ADR 0013 amendée) : Stripe CLI sous profil Compose, passerelle et clés de test en préproduction, pages légales et bandeau selon la passerelle, documentation, correctifs de l'audit court, regex en \z
```
