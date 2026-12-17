# Branches obsolètes : `feature/14/traduction`, `feature/16/expedition`, `fix/ci-audit-importmap`

- **Date** : 2026-12-17 21:54
- **Branche** : feature/mailpit-dev

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | diagnostic par `git` et l'API publique de GitHub, suppression des branches locales, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `documentation-dev/2026-12-17_21-54_Branches-obsoletes-14-16-et-ci-audit.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `feature/14/traduction` (`19033e9`) et `fix/ci-audit-importmap` (`a4b18d9`) : entièrement contenues dans `main` (0 commit d'avance). Leur dernière CI (2026-12-12, push forcé de la réécriture de l'historique) a échoué à « Audit Composer » : le `composer.lock` de l'époque contient des paquets signalés depuis (nelmio 3.9.0, Symfony avant 7.4.27). Ce n'est pas un défaut actuel : `main` passe l'audit.
- `feature/16/expedition` (`b83583d`) : un seul commit hors de `main` (« mise à jour de la mémoire », ligne du 2026-12-13 13:28), **déjà présent dans `main`** par un autre chemin. La PR #55 (ouverte le 2026-12-17) est donc en conflit (`dirty`) et sans objet.
- Les trois branches locales ont été supprimées par Claude ; l'utilisatrice les a supprimées sur GitHub, ce qui a fermé la PR #55 (vérifié par `git ls-remote` et l'API publique).

## Raison

Demande de l'utilisatrice : « règle les problèmes » des trois branches. Les mettre à jour n'aurait servi à rien : elles sont fusionnées. La bonne réparation est de les retirer.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
docs: branches obsolètes 14, 16 et ci-audit-importmap retirées, mémoire à jour
```
