# Correction de la chaîne de traçabilité des agents

<!-- Rédigée par la session principale. -->

- **Date** : 2026-11-30 12:02
- **Branche** : feature/04-update-doc

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | application des corrections issues de l'essai du 2026-11-30 11:56, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié (§7)
- `.claude/models.md` — modifié
- `.claude/agents/admin-crud.md` — modifié (« Fin de mission » normalisée)
- `.claude/agents/architecte.md` — modifié (« Fin de mission » normalisée)
- `.claude/agents/auditeur-securite.md` — modifié (« Fin de mission » normalisée)
- `.claude/agents/debogueur.md` — modifié (« Fin de mission » normalisée)
- `.claude/agents/dev-symfony.md` — modifié (« Fin de mission » normalisée)
- `.claude/agents/devops.md` — modifié (« Fin de mission » normalisée)
- `.claude/agents/migrations.md` — modifié (« Fin de mission » normalisée)
- `.claude/agents/testeur.md` — modifié (« Fin de mission » normalisée)
- `.claude/agents/redacteur-docs.md` — modifié (périmètre sans `documentation-dev/`, « Fin de mission » normalisée)
- `.claude/agents/verificateur.md` — modifié (arrêt si prérequis absents, « Fin de mission » ajoutée)
- `documentation-dev/_modele.md` — modifié
- `.claude/MEMORY.md` — modifié (décision)
- `documentation-dev/2026-11-30_12-02_Correction-tracabilite-agents.md` — créé

## Résumé des changements

- Une seule règle : **la session principale** rédige les fiches de `documentation-dev/`, une par action ou enchaînement ; `redacteur-docs` se limite à `docs/` et au `README.md` (`CLAUDE.md` §7, `models.md`, `redacteur-docs.md`).
- Compte rendu « Fin de mission » normalisé dans les 10 agents : agent, niveau, fichiers avec statut, résumé, raison, commit proposé (plus un verdict pour `verificateur`).
- `verificateur` : ne lance plus aucune commande si `compose.yaml` ou `bin/console` manquent (verdict « non exécutable »).
- `_modele.md` : colonne « Rôle / résultat », session principale toujours listée avec le modèle réellement utilisé, ligne « Échecs et reprises », section « Vérification », date et branche obtenues par commande.

## Raison

Constats de l'essai de traçabilité (fiche `2026-11-30_11-56_Essai-tracabilite-agents.md`) : contradiction sur l'auteur des fiches, comptes rendus incomplets, `verificateur` sans fin de mission, modèle sans champ de vérification. Choix de l'utilisateur : la session principale écrit les fiches.

## Vérification

Sans objet (aucun code modifié, uniquement de la documentation et de la configuration d'agents).

## Message de commit proposé

```
docs: normaliser la traçabilité des agents (fiches par la session principale)
```
