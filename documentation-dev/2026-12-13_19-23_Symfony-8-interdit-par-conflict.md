# Symfony 8 interdit par `conflict` pour Dependabot

- **Date** : 2026-12-13 19:23
- **Branche** : fix/dependabot-symfony-conflict

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Analyse des PR Dependabot #35 à #38 (lock de la #37 : 13 composants en 8.x), brief, arrêt d'un shell oublié, fiche et mémoire |
| devops | sonnet | Section `conflict` (57 composants `>=8.0`, générée depuis le lock), garde-fou étendu, montées 7.4.26 et UX 3.9, preuve sans Flex, doc |
| verificateur | haiku | OK : **1160 tests verts** (98 s + 248 s + 179 s), zéro dépréciation, garde-fou, contrôleurs UX résolus, `importmap:audit`, lints, PHPStan, CS, audit |

**Échecs et reprises** : aucun. Un shell resté actif depuis le lot 3 de l'étape 16 (commande en arrière-plan de `testeur`, bloquée sur `cat` depuis 3 h 30) a été arrêté par la session principale.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `scripts/verifier-symfony-lts.php` — modifié
- `.github/dependabot.yml` — modifié
- `docs/devops/github-actions.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- La PR Dependabot #37 (fermée) annonçait des montées 7.4.26, mais son lock remontait 13 composants transitifs en 8.x ; le garde-fou l'a bloquée.
- `composer.json` : `conflict` interdit `>=8.0` pour chaque composant Symfony du périmètre (Composer n'accepte pas de joker) ; Composer l'applique sans Flex, donc Dependabot aussi. Preuve sur copie jetable, `--no-plugins` : 20 composants proposés en 8.x avant, aucun après.
- Garde-fou : échoue aussi si un composant du périmètre n'a pas son entrée `conflict` (un nouveau transitif ne passe pas).
- Montées faites proprement avec Flex : 19 composants en 7.4.26, Symfony UX 3.9 (`stimulus-bundle`, `ux-live-component`, `ux-turbo`), deux polyfills ; aucun autre paquet.
- À retirer au passage à Symfony 8 (documenté).

## Raison

Chaque PR Dependabot du groupe symfony aurait été bloquée par le garde-fou ; il faut que Dependabot ne puisse plus résoudre en 8.x.

## Vérification

`verificateur` : **OK** — 1160 tests verts, zéro dépréciation, garde-fou, UX résolu, lints, PHPStan, CS, audits.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, règle des versions).

## Message de commit proposé

```
fix(deps): interdire Symfony >=8.0 par composant (conflict) pour Dependabot qui tourne sans Flex, garde-fou de CI étendu, montées Symfony 7.4.26 et Symfony UX 3.9, documentation
```
