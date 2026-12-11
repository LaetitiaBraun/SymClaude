# ADR 0011 proposée : pianos droits et filtre par catégorie

- **Date** : 2026-12-11 10:48
- **Branche** : fix/ci-audit-importmap (à reporter sur une branche dédiée créée par l'utilisatrice)

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Analyse de la demande, recueil des choix de l'utilisatrice (filtre par catégorie, rendu 3D dans le même style, 12 pianos droits), brief de l'architecte, rédaction de la fiche |
| architecte | opus (claude-opus-5-5) | ADR 0011 rédigée au statut « Proposée » (filtre `?categorie=<slug>`, `Category.forme` et `Category.slug`, image et son du piano droit, 12 pianos droits de démo, textes généralisés, 4 lots, 11 décisions à valider) — fait |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0011-pianos-droits-et-filtre-par-categorie.md` — créé
- `documentation-dev/2026-12-11_10-48_ADR-0011-pianos-droits-proposee.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- ADR 0011 proposée : pianos droits au catalogue, filtre par catégorie en liens simples (`/?categorie=pianos-droits`, slug français stocké dans `category.slug`), forme (`queue`/`droit`) portée par `Category` (une migration sur `category`), rendu 3D du piano droit (`DessinPianoDroit`, `PianoCamera`/`PianoCanvas` réutilisés, non-régression des images des pianos à queue par empreintes SHA-256), son selon la hauteur, 12 pianos droits de démo aux rangs 12 à 23 (UUID des pianos à queue inchangés), textes généralisés en fr/en/ja, 4 lots.
- Aucun code ni migration.

## Raison

L'utilisatrice revient sur son choix du 2026-12-02 (une seule catégorie « Pianos à queue ») : les pianos droits sont la majorité des pianos achetés par des particuliers.

## Vérification

Sans objet (documentation seulement).

## Mémoire

`.claude/MEMORY.md` : ligne « ADR 0011 proposée » (architecte) et « Point de reprise ».

## Message de commit proposé

```
docs: ADR 0011 proposée (pianos droits, filtre par catégorie, forme et slug de catégorie, image et son du piano droit, démo de 24 pianos)
```
