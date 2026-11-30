# Correction des écarts de traçabilité et du .gitignore

<!-- Rédigée par la session principale. -->

- **Date** : 2026-11-30 12:08
- **Branche** : feature/04-update-doc

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | correction des 6 écarts relevés par l'essai n° 2, `.gitignore`, `MEMORY.md`, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié (§8 : mise à jour de la mémoire ; §9 : ADR rédigés par `architecte`)
- `.claude/models.md` — modifié (règles transverses)
- `.claude/MEMORY.md` — modifié (Point de reprise)
- `.claude/agents/admin-crud.md` — modifié (niveau réellement utilisé)
- `.claude/agents/architecte.md` — modifié (outil Edit, seul rédacteur des ADR, niveau réellement utilisé)
- `.claude/agents/auditeur-securite.md` — modifié (niveau réellement utilisé)
- `.claude/agents/debogueur.md` — modifié (niveau réellement utilisé)
- `.claude/agents/dev-symfony.md` — modifié (liste des fichiers transmise à `verificateur`, niveau réellement utilisé)
- `.claude/agents/devops.md` — modifié (niveau réellement utilisé)
- `.claude/agents/migrations.md` — modifié (niveau réellement utilisé)
- `.claude/agents/redacteur-docs.md` — modifié (ADR retirés du périmètre, niveau réellement utilisé)
- `.claude/agents/testeur.md` — modifié (niveau réellement utilisé)
- `.claude/agents/verificateur.md` — modifié (liste des fichiers transmise, niveau réellement utilisé)
- `documentation-dev/_modele.md` — modifié (une ligne par fichier, niveau réel, verdict « non exécutable », section « Mémoire »)
- `documentation-dev/2026-11-30_12-02_Correction-tracabilite-agents.md` — modifié (liste des fichiers : une ligne par fichier, sans doublon)
- `.gitignore` — modifié
- `documentation-dev/2026-11-30_12-08_Correction-ecarts-tracabilite-et-gitignore.md` — créé

## Résumé des changements

1. Fiche de 12:02 : glob `.claude/agents/*.md` et doublons remplacés par une ligne par fichier. (La modification de `CLAUDE.md` §6 relevée par l'architecte appartient à l'action de 11:51, déjà consignée dans sa fiche.)
2. Verdict « non exécutable » : attendu tant que la stack n'existe pas (noté dans la fiche, commit toujours proposé, à revérifier plus tard) ; une fois la stack en place, incident confié à `devops`.
3. La session principale transmet à `verificateur` la liste cumulée des fichiers de l'enchaînement (à défaut : `git status --porcelain`).
4. Surclassement : relance avec le modèle supérieur, niveau réellement utilisé indiqué dans le compte rendu et dans la fiche.
5. `.claude/MEMORY.md` : la session principale met à jour le « Point de reprise » à la fin de chaque tâche significative ; `architecte` n'y ajoute que ses décisions. Point de reprise actualisé.
6. ADR : rédigés uniquement par `architecte`, qui reçoit l'outil Edit (ajouts ciblés dans `MEMORY.md`).
- `.gitignore` : `.env.local`, `.env.local.php`, `.env.*.local`, `/vendor/`, `/var/`, `/public/bundles/`, `/public/assets/`, `/public/uploads/`, `/public/media/`, `/.phpunit.cache/`, `/phpunit.xml` (vérifié avec `git check-ignore`).

## Raison

Écarts relevés lors de l'essai n° 2 (fiche `2026-11-30_12-05_Essai-2-tracabilite-agents.md`) et `.gitignore` signalé par `devops` : éviter de committer des secrets avant l'étape 1. Demande de l'utilisateur.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » (2026-11-30, `feature/04-update-doc`).

## Message de commit proposé

```
docs: combler les écarts de traçabilité et compléter le .gitignore
```
