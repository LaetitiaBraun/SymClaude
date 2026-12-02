# Vue d'ensemble de l'architecture

- **Date** : 2026-12-02 10:12
- **Branche** : feature/03-install-dev-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; relecture contre `composer.lock`, `security.yaml`, `doctrine.yaml`, `PLAN.md` et `CLAUDE.md` ; trois corrections ; mise à jour de `PLAN.md` et de la mémoire ; rédaction de la fiche |
| redacteur-docs | haiku | Rédaction de `docs/architecture/overview.md` : OK, avec trois inexactitudes corrigées en relecture |

**Échecs et reprises** : aucun renvoi à l'agent ; corrections faites directement par la session principale (voir ci-dessous).

## Fichier(s) modifié(s)

- `docs/architecture/overview.md` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_10-12_Doc-architecture-overview.md` — créé

## Résumé des changements

- Nouvelle page `docs/architecture/overview.md`. Chaque élément porte un badge « En place », « Prévu (étape N) » ou « À définir ». Sections :
  1. objet du projet ;
  2. schéma technique Mermaid ;
  3. stack avec les versions de `composer.lock` ;
  4. organisation du code, existante et prévue (noms imposés par `CLAUDE.md` distingués des propositions : `src/Dto`, `src/Payment`) ;
  5. modèle de données cible (UUIDv7, centimes, snapshot `OrderItem` ; catégories de pianos « À définir ») ;
  6. flux : panier Live, workflow `order_process`, paiement factice, médias ;
  7. conventions ;
  8. avancement ;
  9. documents liés.
- Corrections de la session principale :
  - faux « écart de version » retiré : le noyau (`symfony/http-kernel`) est bien en 7.4.25 et `framework-bundle` en 7.4.24, ce qui est normal ;
  - diagramme d'états : retrait des transitions `paid → refunded` et `shipped → refunded`, inventées. Seule la chaîne fixée par `CLAUDE.md` est gardée ; `refunded` est signalé sans transition d'entrée, et `shipped` / `refunded` sont rattachés à « Plus tard » de `PLAN.md` ;
  - `security.yaml` décrit exactement : fournisseur `users_in_memory` vide, et non « un utilisateur en mémoire ».
- `PLAN.md` (étape 12) et mémoire (« À faire », « Point de reprise ») mis à jour.

## Raison

§9 de `CLAUDE.md` et étape 12 de `PLAN.md` : documenter l'architecture, en séparant l'existant de la cible, avant l'étape 4 (modèle de données).

## Vérification

Sans objet (documentation seulement). Relecture croisée de la session principale contre `composer.lock`, `config/packages/security.yaml`, `config/packages/doctrine.yaml`, `config/packages/twig_component.yaml`, `PLAN.md` et `CLAUDE.md`. Le rendu Mermaid n'a pas été testé dans un visualiseur.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « À faire » mis à jour.

## Message de commit proposé

```
docs: ajouter la vue d'ensemble de l'architecture
```
