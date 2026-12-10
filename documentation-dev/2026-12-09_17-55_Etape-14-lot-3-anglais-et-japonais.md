# Étape 14, lot 3 — Anglais et japonais

- **Date** : 2026-12-09 17:55
- **Branche** : feature/14/traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration (choix des noms de notes recueilli), lecture du verdict, fiche et point de reprise |
| dev-symfony | sonnet | catalogues en/ja, filtre `prix` et dates par langue, typographie japonaise, CI, tests ; 4 attentes françaises corrigées dans `ComplementsDeLangueTest` |
| verificateur | haiku | « ÉCHEC partiel » requalifié en OK par la session principale (voir Vérification) : 748 tests verts, tous les contrôles OK |

**Échecs et reprises** : premier passage de `dev-symfony` avec 4 échecs (libellés français attendus sous `/en` et `/ja`), corrigés par lui-même ; troisième bloc relancé entièrement par `verificateur` : vert. `verificateur` a encore laissé un bloc basculer en arrière-plan (terminé avec le code 0 avant son compte rendu).

## Fichier(s) modifié(s)

- `.github/workflows/ci.yml` — modifié
- `README.md` — modifié
- `assets/styles/app.css` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/reference.php` — modifié
- `src/Twig/PriceExtension.php` — modifié
- `templates/account/_orders_table.html.twig` — modifié
- `templates/account/commande.html.twig` — modifié
- `templates/emails/reset_password.html.twig` — modifié
- `templates/emails/reset_password.txt.twig` — modifié
- `templates/emails/verification.html.twig` — modifié
- `templates/emails/verification.txt.twig` — modifié
- `tests/Functional/Commande/HistoriqueEtDetailDesCommandesTest.php` — modifié
- `tests/Functional/Commande/PassageDeCommandeTest.php` — modifié
- `tests/Functional/Langue/ComplementsDeLangueTest.php` — modifié
- `tests/Functional/Langue/SocleDeLangueTest.php` — modifié
- `tests/Unit/Twig/PriceExtensionTest.php` — modifié
- `documentation-dev/2026-12-09_17-55_Etape-14-lot-3-anglais-et-japonais.md` — créé
- `tests/Architecture/TraductionsCompletesTest.php` — créé
- `tests/Functional/Langue/TraductionsAnglaisJaponaisTest.php` — créé
- `tests/Unit/Twig/DatesParLangueTest.php` — créé
- `translations/emails+intl-icu.en.yaml` — créé
- `translations/emails+intl-icu.ja.yaml` — créé
- `translations/messages+intl-icu.en.yaml` — créé
- `translations/messages+intl-icu.ja.yaml` — créé
- `translations/validators+intl-icu.en.yaml` — créé
- `translations/validators+intl-icu.ja.yaml` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-09_17-55_Etape-14-lot-3-anglais-et-japonais.md` — créé

## Résumé des changements

- Catalogues `en` et `ja` pour `messages`, `validators` et `emails` (YAML ICU, mêmes clés que le français ; pluriels `one`/`other` en anglais, `other` en japonais ; japonais en です・ます, guillemets 「」).
- Noms de notes du clavier par langue (choix de l'utilisatrice, 2026-12-09) : fr Do, Do dièse… ; en C, C sharp… B (en toutes lettres pour les lecteurs d'écran) ; ja ド, ド♯… シ ; numérotation d'octave inchangée.
- Filtre `prix` selon la langue courante, en entiers : fr « 16 500,00 € », en et ja « €16,500.00 » (format de l'ADR) ; prix toujours en euros.
- Dates par `twig/intl-extra` (ajouté à `composer.json`) : `format_date`/`format_datetime` en `Europe/Brussels` (« 8 déc. 2026 », « Dec 8, 2026 », « 2026/12/08 ») ; `config/reference.php` régénéré par Flex.
- Typographie japonaise : `:root:lang(ja)` ajoute les polices japonaises système après les piles latines (aucune police distante), sans italique ni espacement des lettres, `line-break: strict`, `word-break: auto-phrase`.
- CI : `lint:yaml config/ translations/`, `lint:translations`, `debug:translation {en,ja} --only-missing` pour `messages` et `emails`.
- Tests : `TraductionsCompletesTest` (parité des clés et des paramètres ICU, 3 domaines × 2 langues, noms de notes), `DatesParLangueTest`, `PriceExtensionTest` étendu, `TraductionsAnglaisJaponaisTest` (accueil, panier, connexion, détail sous `/en` et `/ja`).
- Mention « traduction japonaise non relue par un locuteur natif » dans `README.md` et en tête des catalogues ja ; mention visible sur le site au lot 5 (pages légales).

## Raison

Lot 3 de l'ADR 0010 : rendre le site public lisible en anglais et en japonais, sans toucher au contenu des pianos (lot 4).

## Vérification

`verificateur` : lint conteneur, Twig (41), YAML (44), `lint:translations` OK ; PHPStan sans erreur (203 fichiers) ; PHP-CS-Fixer 0 fichier sur 207 ; PHPUnit **748 tests verts** (152 + 366 + 230). Il a conclu « ÉCHEC partiel » à cause de 6 messages `validators` sans traduction en/ja (`Dto/Admin`, `Service/Admin`, `UniqueEntity` de `Category`) : ce sont les messages du back-office laissés en français par décision de l'utilisatrice (2026-12-09), jamais affichés sur le site public ; requalifié en **OK**. Restent signalés, non bloquants : 25 clés `EasyAdminBundle` en ja (back-office) et `paginator.*`/`download` dans `_undefined` (EasyAdmin, absents aussi en fr). Non vérifié : rendu dans un navigateur (polices japonaises, aide du clavier en ja, lecture de « ド♯ » par un lecteur d'écran).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire » et « Décisions » (noms de notes).

## Message de commit proposé

```
feat: anglais et japonais (catalogues, filtre prix et dates par langue, noms de notes, typographie japonaise, tests de complétude, lints de traduction en CI)
```
