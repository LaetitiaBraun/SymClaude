# Tri des anciennes branches de GitHub

- **Date** : 2026-12-17 22:14
- **Branche** : chore/branches-obsoletes

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | comparaison de chaque branche de GitHub et de chaque branche locale avec `main` (`e36de5c`), rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `documentation-dev/2026-12-17_22-14_Tri-des-anciennes-branches.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Lecture de GitHub par `git fetch` en HTTPS vers `refs/lecture-github/*` (références rafraîchies au préalable).
- **Les 31 branches de GitHub autres que `main` sont toutes entièrement contenues dans `main`** (0 commit d'avance, `git rev-list --count main..branche`) : `feature/01` à `feature/18` (sauf 09, 14, 16, absentes), `feature/mailpit-dev`, 5 `chore/…`, 3 `fix/…`, 7 `dependabot/…`.
- Aucune PR ouverte.
- Les 17 branches locales (hors `main` et `chore/branches-obsoletes`) sont elles aussi toutes contenues dans `main`.
- Rien n'a été supprimé par Claude : commandes de suppression données à l'utilisatrice.

## Raison

Demande de l'utilisatrice : vérifier les anciennes branches fusionnées avant de les supprimer.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
docs: tri des anciennes branches, toutes fusionnées dans main
```
