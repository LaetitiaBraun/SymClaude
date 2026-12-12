# Retrait de la ligne co-auteur Claude de l'historique

- **Date** : 2026-12-12 21:30
- **Branche** : feature/15/pianos-droits

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Diagnostic (3 commits avec `Co-Authored-By: Claude Opus 5.5`), script de réécriture testé sur une copie jetable, vérifications sur GitHub (API publique), fiche et mémoire |

**Échecs et reprises** : le shell de Claude n'a pas accès à GitHub (ni clé SSH, ni `gh`) ; script lancé par l'utilisatrice depuis son terminal. Premier envoi : `main` refusée par la règle « Protect main » (GH013, push forcé interdit) ; règle désactivée par l'utilisatrice, `main` poussée au second passage.

## Fichier(s) modifié(s)

- `var/retirer-co-auteur-claude.sh` — créé (non versionné)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Claude apparaissait comme contributeur du dépôt à cause de la ligne `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` dans `4674b78`, `3cc2b79` et `9d0f343`.
- Script : réécrit seulement les commits porteurs de la ligne et leurs descendants (mêmes arbres, auteurs, dates), sauvegarde sous `refs/sauvegarde-co-auteur/`, contrôle du contenu, push en `--force-with-lease`.
- Nouveaux identifiants : `4674b78` → `19033e9`, `4cec2f5` → `b4fb655` (PR #23), `16e168a` → `fbc7c4c` (PR #21), `3cc2b79` → `a4b18d9`, `d65d338` → `245bf08` (PR #24), `9d0f343` → `130265f`, `f9ff603` → `17161fe` (PR #25, `main`), `c5c9e5b` → `34c2f30`.
- GitHub vérifié : 0 ligne sur `main`, `feature/15/pianos-droits`, `feature/14/traduction`, `fix/ci-audit-importmap`.
- Règle pour la suite : aucun message de commit proposé ne porte de mention d'attribution à Claude.

## Raison

Demande de l'utilisatrice : retirer Claude des contributeurs du dépôt.

## Vérification

Sans objet (aucun code modifié) ; contenu identique avant et après réécriture pour chaque branche (`git diff --quiet`).

## Mémoire

`.claude/MEMORY.md` mis à jour (Décisions : pas de ligne co-auteur, correspondance des identifiants ; Point de reprise du lot 2).

## Message de commit proposé

Sans objet (à joindre au commit du lot 3).
