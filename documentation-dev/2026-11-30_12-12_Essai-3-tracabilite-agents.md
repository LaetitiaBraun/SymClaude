# Essai n° 3 de traçabilité des agents (lecture seule)

<!-- Rédigée par la session principale. -->

- **Date** : 2026-11-30 12:12
- **Branche** : feature/04-update-doc

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, transmission de la liste des fichiers à `verificateur`, instantané `git status` avant/après, rédaction de la fiche |
| verificateur | haiku | verdict « non exécutable », aucune commande lancée ; liste des fichiers transmise bien prise en compte ; modèle réel indiqué (pas de surclassement) |
| auditeur-securite | opus | audit des secrets (`.gitignore` + 38 commits, toutes références) : aucun secret réel committé ; 0 critique, 0 haute, 4 moyennes, 5 basses |
| architecte | opus | les 6 écarts de l'essai n° 2 sont corrigés ; 3 manques réels restants |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `documentation-dev/2026-11-30_12-12_Essai-3-tracabilite-agents.md` — créé

Aucun autre fichier modifié par l'essai. Seul nouveau fichier non suivi : `Cahier des charges — TP-WEB2026 Symfony With Claude.md`, ajouté par l'utilisateur pendant l'essai (hors agents).

## Résumé des changements

- **Traçabilité** : les trois agents ont rendu le compte rendu normalisé sans consigne de format dans le prompt ; règles « liste des fichiers transmise » et « modèle réellement utilisé » appliquées.
- **Manques restants (`architecte`)** :
  1. `models.md` : deux règles concurrentes après deux échecs (renvoi à `debogueur` contre surclassement) — ordre de priorité à fixer.
  2. `dev-symfony.md` : « génère la migration (ou délègue à `migrations`) » — un sous-agent ne peut pas déléguer, risque de double `make:migration` ; trancher qui génère.
  3. `CLAUDE.md` §7 : la section « Mémoire » du modèle n'est pas citée.
- **Sécurité (`auditeur-securite`)**, constats vérifiés par la session principale :
  - M1 : `.claude/settings.local.json` exclu seulement par la config Git globale de l'utilisateur (`~/.config/git/ignore`), pas par le `.gitignore` du dépôt.
  - M2 : manquent `compose.override.yaml`, `/config/secrets/prod/prod.decrypt.private.php`, `/assets/vendor/`.
  - M3 : manquent dumps (`*.sql`, `*.sql.gz`, `*.dump`), clés et certificats, fichiers locaux `docker/`.
  - M4 (pour l'étape 1) : publier les ports de dev sur `127.0.0.1:` seulement (constat sur les branches `origin/testTI/*`).
  - Basses : identifiants de démo à cantonner à dev/test, `*:Zone.Identifier` à ignorer, `/public/uploads/` ignoré en entier (garder un `.gitkeep`).

## Raison

Demande de l'utilisateur : refaire l'essai de traçabilité après les corrections de 12:08.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

Inchangé (essai sans modification ; les correctifs proposés restent à décider).

## Message de commit proposé

```
docs: consigner le troisième essai de traçabilité des agents
```
