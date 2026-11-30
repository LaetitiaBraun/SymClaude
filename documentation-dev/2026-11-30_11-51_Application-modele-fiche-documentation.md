# Application du modèle de fiche de documentation

- **Date** : 2026-11-30 11:51
- **Branche** : main

## Agents intervenus

| Agent | Niveau |
|-------|--------|
| session principale | opus |

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `.claude/models.md` — modifié
- `.claude/agents/redacteur-docs.md` — modifié
- `documentation-dev/_modele.md` — modifié (saut de ligne final)
- `documentation-dev/2026-11-30_11-51_Application-modele-fiche-documentation.md` — créé

## Résumé des changements

- `CLAUDE.md` §7 : reformulation en liste (nom du fichier, vérification de la dernière fiche avant création, contenu selon `documentation-dev/_modele.md`). « Vérifier le dernier numéro » remplacé par une vérification de la dernière fiche / de l'horodatage, les fiches n'étant pas numérotées.
- `CLAUDE.md` §6 : renvoi à `models.md` mis à jour (règles de choix, enchaînements types, règles transverses).
- `.claude/models.md` : section « Enchaînements types » rétablie (référencée par `CLAUDE.md` §6) au-dessus des nouvelles « Règles transverses » ; lien `@documentation-dev/_modele.md` remplacé par un chemin entre backticks (l'import `@` ne fonctionne pas dans un fichier non importé).
- `.claude/agents/redacteur-docs.md` : l'ancien format `Agent: <nom> <Modele: …>` remplacé par le modèle `_modele.md`.

## Raison

Demande de l'utilisateur : vérifier et appliquer les changements de `CLAUDE.md` et du nouveau modèle `documentation-dev/_modele.md`. Le texte de §7 était incohérent (numérotation inexistante, ponctuation manquante) et l'ancien format de ligne `Agent:` subsistait dans l'agent `redacteur-docs`.

## Message de commit proposé

```
docs: adopter le modèle de fiche documentation-dev/_modele.md
```
