# Diagnostic de la configuration Claude Code (/doctor)

- **Date** : 2026-11-30 16:12
- **Branche** : feature/03-install-dev-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic en lecture seule (installation, réglages, agents, transcripts, version), correction de `CLAUDE.md`, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `documentation-dev/2026-11-30_16-12_Diagnostic-claude-code.md` — créé

Hors dépôt : `~/.claude/settings.json` (réglage utilisateur, non versionné) — `permissions.defaultMode` passé à `"auto"`.

## Résumé des changements

- Diagnostic :
  - Claude Code 2.1.332, la dernière version, installé via npm global, sans doublon d'installation.
  - Tous les réglages se lisent correctement ; les 10 agents sont valides, sans collision de nom.
  - Aucun hook, aucun serveur MCP configuré dans les fichiers, aucun refus de commande enregistré.
  - Historique trop court (5 sessions sur une journée) pour juger les extensions inutilisées.
- `CLAUDE.md` §1 : phrase périmée corrigée (« la stack Docker `compose.yaml` existe ; le squelette Symfony n'est pas encore créé »).
- Mode de permission par défaut : auto (réglage utilisateur).

## Raison

Maintenir une configuration saine et un `CLAUDE.md` exact : l'ancienne phrase faisait croire à chaque session que la stack Docker n'existait pas.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

Inchangé.

## Message de commit proposé

```
docs: actualiser l'état du dépôt dans CLAUDE.md (stack Docker créée)
```
