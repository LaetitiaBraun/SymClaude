# Mise à jour de sécurité : nelmio/security-bundle 3.9.1

- **Date** : 2026-12-12 22:07
- **Branche** : feature/15/pianos-droits

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Diagnostic de la CI de la PR #26 (API publique : étape « Audit Composer (avant installation) » en échec), `composer update nelmio/security-bundle`, analyse de la réserve CSP, fiche et mémoire |
| verificateur | haiku | OK : audit Composer, lints, PHPStan, PHP-CS-Fixer, **991 tests verts** ; réserve sur `'unsafe-inline'` dans l'en-tête CSP de dev |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `config/reference.php` — modifié (régénéré par Symfony)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `nelmio/security-bundle` 3.9.0 → 3.9.1 (contrainte `^3.9.1`) : avis PKSA-hbrn-2tfs-m53n (haute, signatures de cookies signés réutilisables) et PKSA-xz2n-bgpt-rbmw (moyenne, détection des redirections externes contournable), publiés le 2026-12-08.
- Aucune des deux fonctions n'est utilisée (seule la CSP est configurée) : pas de faille exploitable dans le projet, mais `composer audit --locked` bloquait la CI de toutes les branches.
- Réserve de `verificateur` levée : le `'unsafe-inline'` de l'en-tête CSP en dev est ajouté par la barre de débogage de Symfony (`WebProfilerBundle`, `ContentSecurityPolicyHandler`, avec son nonce hexadécimal), absente en production ; la configuration nelmio (`level1_fallback: false`, politique `enforce` seule) est inchangée.

## Raison

CI de la PR #26 en échec à l'audit Composer.

## Vérification

`verificateur` : **OK** — `composer audit --locked` sans avis, 991 tests verts, lints, PHPStan et PHP-CS-Fixer sans erreur ; CSP envoyée avec le nonce de nelmio identique à celui des balises.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise).

## Message de commit proposé

```
fix(deps): nelmio/security-bundle 3.9.1 (avis de sécurité du 2026-12-08 sur les cookies signés et les redirections externes, fonctions non utilisées ; audit Composer de la CI débloqué)
```
