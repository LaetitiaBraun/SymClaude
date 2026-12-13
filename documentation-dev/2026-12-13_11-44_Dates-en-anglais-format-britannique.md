# Dates en anglais au format britannique

- **Date** : 2026-12-13 11:44
- **Branche** : feature/16/expedition

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Recensement des usages de `format_date`/`format_datetime`, brief, fiche et mémoire |
| dev-symfony | sonnet | `Langue::localeDeFormatage()`, `DatesExtension` (filtres `date_site`, `date_heure_site`), 8 gabarits, tests ; tests ciblés verts |
| verificateur | haiku | OK : **1097 tests verts** (101 s + 249 s + 161 s), lints, traductions, `schema:validate`, audit, PHPStan, CS ; plus aucun `format_date`/`format_datetime`/`format_time` dans `templates/` |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `src/Enum/Langue.php` — modifié
- `src/Twig/DatesExtension.php` — créé
- `templates/account/_orders_table.html.twig` — modifié
- `templates/account/commande.html.twig` — modifié
- `templates/emails/verification.html.twig` — modifié
- `templates/emails/verification.txt.twig` — modifié
- `templates/emails/reset_password.html.twig` — modifié
- `templates/emails/reset_password.txt.twig` — modifié
- `templates/emails/commande_expediee.html.twig` — modifié
- `templates/emails/commande_expediee.txt.twig` — modifié
- `tests/Unit/Twig/DatesParLangueTest.php` — modifié
- `tests/Functional/Commande/HistoriqueEtDetailDesCommandesTest.php` — modifié
- `tests/Integration/Mailer/EmailsAvancementCommandeTest.php` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Correspondance unique `Langue::localeDeFormatage()` : `en` → `en_GB`, sinon la langue elle-même ; routage `/en/` et catalogues inchangés.
- Filtres `date_site(style)` et `date_heure_site(styleDate, styleHeure)` : locale lue sur le traducteur (suit la requête et `LocaleSwitcher` pour les emails), fuseau `Europe/Brussels`.
- Rendus anglais : « 8 Dec 2026 », « 8 December 2026 », « 8 Dec 2026, 15:30 » (24 h) ; français et japonais inchangés.

## Raison

Décision de l'utilisatrice du 2026-12-13 : l'anglais du site est britannique, les dates doivent le suivre (relevé par `testeur` au lot 2).

## Vérification

`verificateur` : **OK** — 1097 tests verts, lints, PHPStan, PHP-CS-Fixer, audit.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise).

## Message de commit proposé

```
feat: dates en anglais au format britannique (Langue::localeDeFormatage, filtres date_site et date_heure_site, fuseau Europe/Brussels), tests
```
