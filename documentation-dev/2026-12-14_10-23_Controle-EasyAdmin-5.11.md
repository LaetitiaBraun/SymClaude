# Contrôle du gabarit surchargé après EasyAdmin 5.11.0

- **Date** : 2026-12-14 10:23
- **Branche** : chore/controle-easyadmin-5.11

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Comparaison du gabarit d'origine `flash_messages.html.twig` entre EasyAdmin 5.10.4 et 5.11.0 (identiques), commentaire de la surcharge mis à jour, tests du back-office, fiche et mémoire |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `templates/bundles/EasyAdminBundle/flash_messages.html.twig` — modifié (commentaire seulement)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- PR Dependabot #42 (EasyAdmin 5.10.4 → 5.11.0) fusionnée par l'utilisatrice ; la mémoire impose de recomparer la surcharge des messages flash (échappement au lieu de `|raw`, correctif de l'audit de l'étape 11) à chaque montée d'EasyAdmin.
- Gabarit d'origine identique en 5.10.4 et 5.11.0 (sources GitHub des deux étiquettes) ; la surcharge ne diffère toujours que par `{{ flash_message }}` ; commentaire daté.

## Raison

Règle de la mémoire (back-office, correctifs de l'audit du 2026-12-04).

## Vérification

Sans `verificateur` (commentaire Twig seulement) : `lint:twig` OK, `MessagesFlashEchappesTest` (2 tests) et `tests/Functional/Admin` (176 tests) verts en local sous EasyAdmin 5.11.0 ; suite complète verte en CI sur `main` (`a18bed8`).

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise).

## Message de commit proposé

```
chore: surcharge des messages flash d'EasyAdmin recomparée en 5.11.0 (gabarit d'origine inchangé), mémoire à jour
```
