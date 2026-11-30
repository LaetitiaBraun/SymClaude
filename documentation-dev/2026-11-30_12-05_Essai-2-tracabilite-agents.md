# Essai n° 2 de traçabilité des agents (lecture seule)

<!-- Rédigée par la session principale. -->

- **Date** : 2026-11-30 12:05
- **Branche** : feature/04-update-doc

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, instantané `git status` avant/après, rédaction de la fiche |
| verificateur | haiku | verdict « non exécutable » : `compose.yaml` et `bin/console` absents, **aucune commande lancée** (comportement corrigé) |
| devops | sonnet | démon Docker opérationnel (29.9.3) ; `.gitignore` ne contient que `.idea` et n'exclut pas `.env.local` |
| architecte | opus | relecture de la chaîne après correction : règle centrale cohérente, 6 écarts mineurs |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `documentation-dev/2026-11-30_12-05_Essai-2-tracabilite-agents.md` — créé

Aucun autre fichier modifié : `git status` identique avant/après l'essai (seul `.idea/` a bougé, du fait de l'IDE).

## Résumé des changements

- Les prompts ne précisaient **pas** le format du compte rendu : les trois agents ont pourtant rendu le bloc « Fin de mission » normalisé (agent, niveau, fichiers, résumé, raison, commit proposé ; verdict pour `verificateur`). La correction de 12:02 est efficace.
- Écarts relevés par `architecte` (vérifiés par la session principale) :
  1. La fiche de 12:02 est imprécise : `CLAUDE.md` §6 aussi modifié, glob `.claude/agents/*.md` au lieu d'une ligne par fichier, doublons.
  2. Aucune suite prévue pour le verdict « non exécutable » (le seul possible tant que Docker n'existe pas).
  3. Seul `dev-symfony` mentionne que sa liste de fichiers sert à `verificateur` ; la session principale devrait transmettre les fichiers cumulés de l'enchaînement.
  4. La règle « monter d'un niveau » contredit le niveau écrit en dur dans les comptes rendus : la fiche doit noter le modèle réellement utilisé.
  5. Personne n'est chargé de tenir `.claude/MEMORY.md` à jour (« Point de reprise » encore au 2026-11-27, branche `feature/03-install-prerequis`).
  6. ADR : `architecte` et `redacteur-docs` ont tous deux `docs/architecture/decisions/` dans leur périmètre ; `architecte` n'a pas l'outil Edit (réécriture complète de `MEMORY.md`).
- Constat hors traçabilité (`devops`) : compléter `.gitignore` (`.env.local`, `.env.*.local`, `/vendor/`, `/var/`, `/public/uploads/`, `/public/media/`, `.phpunit.cache/`) avant l'étape 1.

## Raison

Demande de l'utilisateur : refaire l'essai de traçabilité après les corrections de 12:02.

## Vérification

Sans objet (aucun code modifié).

## Message de commit proposé

```
docs: consigner le second essai de traçabilité des agents
```
