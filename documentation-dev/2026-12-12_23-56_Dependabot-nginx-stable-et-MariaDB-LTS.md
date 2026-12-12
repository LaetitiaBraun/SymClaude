# Dependabot : nginx sur la branche stable, MariaDB sur la LTS

- **Date** : 2026-12-12 23:56
- **Branche** : chore/dependabot-versions

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Examen des PR Dependabot #9 et #11 (API publique), règles `ignore` dans `.github/dependabot.yml`, documentation, fiche et mémoire |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `.github/dependabot.yml` — modifié
- `docs/devops/github-actions.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- PR #9 (`Dockerfile`, image `nginx-prod`) et #11 (`compose.yaml`, nginx de dev) : pas des doublons, mais toutes deux proposent nginx 1.31, branche mainline (numéro impair), alors que l'ADR 0009 fixe la branche stable (1.30). PR #12 : MariaDB 13.1 au lieu de 11.4 LTS. Les trois sont à fermer par l'utilisatrice.
- `dependabot.yml` : montées mineures et majeures de `nginx` ignorées (écosystèmes `docker` et `docker-compose`) et de `mariadb` (`docker-compose`) ; les nouveaux digests du même tag restent proposés.
- Documentation : règle, passage manuel à la stable ou à la LTS suivante (fichiers à modifier), PR fermées.
- PR #10 (PHP 8.6) laissée ouverte pour un examen à part ; PHP non concerné par ces règles.

## Raison

Éviter que Dependabot repropose à chaque version des montées contraires aux décisions de la stack (nginx stable, MariaDB 11.4 LTS).

## Vérification

Sans objet (configuration et documentation) ; `lint:yaml .github/dependabot.yml` : OK. La validité du fichier pour Dependabot se voit dans l'onglet *Insights > Dependency graph > Dependabot* après la fusion.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, Décisions).

## Message de commit proposé

```
chore(ci): Dependabot ignore les montées mineures et majeures de nginx (branche stable) et de MariaDB (11.4 LTS), documentation
```
