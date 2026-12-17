# Mailpit persistant et lien vers Mailpit en développement

- **Date** : 2026-12-16 20:08
- **Branche** : fix/aide-mot-de-passe

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Modifications, test, documentation, fiche et mémoire |
| verificateur | haiku | Suite complète, lints, PHPStan, PHP-CS-Fixer : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `compose.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `templates/_boite_emails_dev.html.twig` — créé
- `templates/security/connexion.html.twig` — modifié
- `templates/account/index.html.twig` — modifié
- `translations/messages+intl-icu.fr.yaml` — modifié
- `translations/messages+intl-icu.en.yaml` — modifié
- `translations/messages+intl-icu.ja.yaml` — modifié
- `tests/Functional/Security/BoiteEmailsDevTest.php` — créé
- `docs/devops/docker-setup.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-16_20-08_Mailpit-persistant-et-lien-en-developpement.md` — créé

## Résumé des changements

- Mailpit enregistre ses emails dans le volume `mailpit_data` : ils survivent à la recréation du conteneur.
- Encadré « Ouvrir Mailpit » (fr, en, ja) sur la page de connexion et dans « Mon compte » tant que l'adresse n'est pas confirmée.
- Encadré absent hors développement : variable vide par défaut, renseignée seulement sous `when@dev`.
- Documentation Docker : nouveau volume, `MAILPIT_URL`, version de Mailpit corrigée (v1.35.0).

## Raison

L'utilisatrice n'avait pas trouvé l'email de confirmation : il était dans Mailpit, puis avait été effacé à la recréation du conteneur.

## Vérification

`verificateur` : OK. 1559 tests, 10019 assertions, aucun échec ; lints, PHPStan et PHP-CS-Fixer sans erreur.
Persistance contrôlée avec un email d'essai, retrouvé après recréation du conteneur, puis supprimé.

## Mémoire

`.claude/MEMORY.md` mis à jour (« Point de reprise »).

## Message de commit proposé

```
feat: Mailpit conserve ses emails et lien vers Mailpit en développement
```
