# Étape 14, lot 2 — Extraction du français dans `translations/`

- **Date** : 2026-12-09 17:20
- **Branche** : feature/14/traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| (session précédente, 2026-12-08) | inconnu | extraction du français et tests d'architecture ; aucun compte rendu « Fin de mission » conservé, aucune fiche rédigée |
| session principale | opus (Opus 5.5) | état des lieux à la reprise, lancement de la vérification, fiche et point de reprise |
| verificateur | haiku | verdict OK : 710 tests verts ; signale 6 messages de validation du back-office restés en dur |
| session principale | opus (Opus 5.5) | exclusion des messages du back-office documentée dans `AucunTexteEnDurTest` (choix de l'utilisatrice) |

**Échecs et reprises** : la session du 2026-12-08 s'est interrompue sans fiche ni mise à jour de la mémoire ; le travail, indexé mais non committé, a été retrouvé et vérifié le 2026-12-09. Les agents qui l'ont produit ne sont pas connus.

## Fichier(s) modifié(s)

- `assets/controllers/clavier_controller.js` — modifié
- `assets/controllers/son_controller.js` — modifié
- `assets/controllers/theme_controller.js` — modifié
- `src/Controller/AccountController.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/Security/RegistrationController.php` — modifié
- `src/Controller/Security/ResetPasswordController.php` — modifié
- `src/Dto/PasswordResetRequestData.php` — modifié
- `src/Dto/RegistrationData.php` — modifié
- `src/Entity/User.php` — modifié
- `src/Enum/OrderStatus.php` — modifié
- `src/EventSubscriber/LimitesDeDemoSubscriber.php` — modifié
- `src/Exception/CommandeException.php` — modifié
- `src/Exception/EmailDejaUtiliseException.php` — modifié
- `src/Exception/PanierException.php` — modifié
- `src/Exception/QuotaDemoDepasseException.php` — modifié
- `src/Exception/StockInsuffisantException.php` — modifié
- `src/Form/NewPasswordFormType.php` — modifié
- `src/Form/PasswordResetRequestFormType.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Service/CheckoutService.php` — modifié
- `src/Service/EmailVerifier.php` — modifié
- `src/Service/OrderConfirmationMailer.php` — modifié
- `src/Service/PasswordResetService.php` — modifié
- `src/Service/RegistrationService.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/Validator/MotDePasseRobuste.php` — modifié
- `templates/account/_orders_table.html.twig` — modifié
- `templates/account/commande.html.twig` — modifié
- `templates/account/commandes.html.twig` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/admin/dashboard.html.twig` — modifié
- `templates/admin/field/statut.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/bundles/TwigBundle/Exception/error404.html.twig` — modifié
- `templates/bundles/TwigBundle/Exception/error429.html.twig` — modifié
- `templates/catalogue/_clavier.html.twig` — modifié
- `templates/catalogue/_image.html.twig` — modifié
- `templates/catalogue/detail.html.twig` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/commande/recapitulatif.html.twig` — modifié
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `templates/components/CartCounterComponent.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/emails/commande_confirmation.html.twig` — modifié
- `templates/emails/commande_confirmation.txt.twig` — modifié
- `templates/emails/inscription_adresse_existante.html.twig` — modifié
- `templates/emails/inscription_adresse_existante.txt.twig` — modifié
- `templates/emails/reset_password.html.twig` — modifié
- `templates/emails/reset_password.txt.twig` — modifié
- `templates/emails/verification.html.twig` — modifié
- `templates/emails/verification.txt.twig` — modifié
- `templates/paiement/page.html.twig` — modifié
- `templates/panier/index.html.twig` — modifié
- `templates/registration/inscription.html.twig` — modifié
- `templates/reset_password/confirmation.html.twig` — modifié
- `templates/reset_password/demande.html.twig` — modifié
- `templates/reset_password/reinitialiser.html.twig` — modifié
- `templates/security/connexion.html.twig` — modifié
- `tests/Architecture/AucunTexteEnDurTest.php` — créé
- `tests/Architecture/ClesDeTraductionFrancaisesTest.php` — créé
- `tests/Integration/InscriptionConcurrenteEtReinitialisationAtomiqueTest.php` — modifié
- `tests/Integration/Mailer/EmailsAsynchronesTest.php` — modifié
- `tests/Unit/Enum/OrderStatusTest.php` — modifié
- `translations/emails+intl-icu.fr.yaml` — créé
- `translations/messages+intl-icu.fr.yaml` — créé
- `translations/validators+intl-icu.fr.yaml` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-09_17-20_Etape-14-lot-2-extraction-du-francais.md` — créé

## Résumé des changements

- Trois catalogues français au format ICU : `messages` (265 lignes), `validators` (14), `emails` (49), à clés sémantiques.
- Textes en dur remplacés par des clés dans les gabarits publics (catalogue, panier, compte, commande, paiement, sécurité, réinitialisation, erreurs 404 et 429, base, composants Live), les emails, les contrôleurs, les services, les formulaires, les DTO, les exceptions, `OrderStatus` (libellés par clé `commande.statut.*`) et les contrôleurs Stimulus.
- Tests d'architecture `AucunTexteEnDurTest` (pas de texte français en dur hors back-office) et `ClesDeTraductionFrancaisesTest` (clés utilisées présentes dans les catalogues français) ; trois tests existants adaptés.
- Le site reste entièrement en français : les catalogues anglais et japonais viennent au lot 3.

## Raison

Lot 2 de l'ADR 0010 : isoler tous les textes affichés pour pouvoir traduire au lot 3 sans toucher au code.

## Vérification

`verificateur` : **OK** — lint conteneur, Twig (41), YAML `config/` (35) et `translations/` (3) ; PHPStan niveau 6 sans erreur ; PHP-CS-Fixer 0 fichier sur 204 ; PHPUnit 710 tests verts, 3990 assertions (152 + 339 + 219). `debug:translation fr` : 6 messages de validation du back-office hors catalogue (`src/Dto/Admin/AjustementStockData.php`, `src/Service/Admin/CreationAdministrateur.php`, `src/Entity/Category.php` — « Cette catégorie existe déjà. »), cohérents avec l'ADR 0010 (back-office en français seulement) ; décision de l'utilisatrice (2026-12-09) : ils restent en français, exclusion documentée dans le PHPDoc d'`AucunTexteEnDurTest` (commentaire seul ; test relancé : 16 tests OK ; `composer cs` : 0 fichier). Les clés signalées « inutilisées » sont lues dynamiquement (`commande.statut.*`, libellés de formulaires) et couvertes par `ClesDeTraductionFrancaisesTest`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « À faire ».

## Message de commit proposé

```
feat: extraction du français dans translations/ (catalogues messages, validators, emails en ICU), textes en dur remplacés par des clés, tests d'architecture AucunTexteEnDur et ClesDeTraductionFrancaises
```
