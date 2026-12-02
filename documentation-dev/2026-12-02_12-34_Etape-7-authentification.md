# Étape 7 : authentification

- **Date** : 2026-12-02 12:34
- **Branche** : feature/05/conventions-de-code

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; questions à l'utilisatrice (commit préalable, vérification d'email, options) ; tri des constats d'audit ; correction des `use` manquants dans `RegistrationService` et des messages flash ; renforcement de deux assertions ; `PLAN.md`, mémoire, fiche |
| dev-symfony | sonnet | Inscription avec vérification d'email, connexion, déconnexion, « se souvenir de moi », limitation des tentatives, mot de passe oublié, page « Mon compte », DTOs, formulaires, gabarits, emails : OK |
| migrations | sonnet | Migration `Version20261202105655` (`is_verified`, `reset_password_request`), appliquée en dev et en test, réversible : OK |
| testeur | sonnet | Tests fonctionnels de connexion, contrôle d'accès, inscription, mot de passe oublié. Ils ont révélé une **erreur 500 à la réinitialisation du mot de passe** |
| auditeur-securite | opus | En parallèle de `testeur` : audit de l'authentification, 1 faille haute (H1, empoisonnement de l'en-tête Host), 4 moyennes, 6 basses |
| debogueur | opus | Cause de l'erreur 500 : `readonly` sur les identifiants, incompatible avec l'hydratation Doctrine 3.8 sous PHP 8.5 (`ReadonlyAccessor` compare par `!==`). `readonly` retiré des identifiants : OK |
| devops | sonnet | En parallèle de `debogueur` : H1 (`trusted_hosts`, `default_server` nginx 444), en-têtes de sécurité, `server_tokens off`, `expose_php = Off` : OK |
| dev-symfony | sonnet | Corrections de l'audit : limiteurs (M1), inscription concurrente (B4), réinitialisation atomique, `DEFAULT_URI` : OK. **B4 en réalité non effectif** : deux `use` manquants, détecté plus tard par `testeur` |
| architecte | opus | En parallèle : ADR 0005 (pas de `readonly` sur les propriétés Doctrine de type objet), ADR 0001 et 0003 amendées, décisions de la mémoire |
| dev-symfony | sonnet | Application de l'ADR 0005 (`createdAt`, associations), test d'architecture et test d'intégration `refresh()` : OK (83 tests) |
| testeur | sonnet | 15 tests des protections : limiteurs, anti-énumération, hôtes approuvés, inscription concurrente, réinitialisation atomique. Ils ont révélé le bug B4 et des `\x27` affichés littéralement |
| verificateur | haiku | Vérification finale : **OK** |
| redacteur-docs | haiku | `docs/architecture/overview.md` (étape 7 « Fait », section 6.5) et `database-schema.md` (`isVerified`, `ResetPasswordRequest`) : OK |

**Échecs et reprises :**
- **Erreur 500 à la réinitialisation du mot de passe** (« Attempting to change readonly property User::$id ») :
  - `debogueur` a prouvé la cause dans Doctrine 3.8 et retiré `readonly` des identifiants ;
  - `refresh()` échouait aussi sur `createdAt` et sur les associations, donc `architecte` a rédigé l'ADR 0005 et `dev-symfony` l'a appliquée à toutes les propriétés objet.
- **Correction B4 non effective :** `RegistrationService` attrapait `UniqueConstraintViolationException` sans l'importer, si bien que le nom se résolvait en `App\Service\...` et que le `catch` ne correspondait jamais. Le test de `testeur` est resté en échec. La session principale a ajouté les deux `use`.
- **Messages flash :** `\x27`, dans une chaîne PHP entre apostrophes simples, s'affichait tel quel. Il est remplacé par `’`, et les assertions vérifient maintenant le message complet.
- **Cache en mémoire pour les limiteurs en test :** essayé puis abandonné, car le noyau redémarre entre les requêtes et le test de la limitation des tentatives de connexion cassait. Le cache sur disque est conservé et vidé avant chaque test.
- **Option `methods` de `logout` :** elle n'existe pas en 7.4. La méthode POST est imposée par la route.

## Fichier(s) modifié(s)

- `composer.json`, `composer.lock`, `symfony.lock`, `config/bundles.php`, `config/reference.php` — modifiés (verify-email-bundle, reset-password-bundle, rate-limiter)
- `.env` — modifié (`DEFAULT_URI`, `SYMFONY_TRUSTED_HOSTS`)
- `config/packages/security.yaml`, `framework.yaml`, `mailer.yaml`, `messenger.yaml`, `translation.yaml`, `twig.yaml` — modifiés
- `config/packages/rate_limiter.yaml`, `config/packages/reset_password.yaml` — créés
- `compose.yaml`, `docker/nginx/default.conf`, `docker/php/conf.d/dev.ini` — modifiés
- `docker/nginx/security-headers.conf` — créé
- `src/Entity/User.php`, `Category.php`, `Product.php`, `Order.php`, `OrderItem.php` — modifiés (`isVerified`, ADR 0005)
- `src/Entity/ResetPasswordRequest.php`, `src/Repository/ResetPasswordRequestRepository.php` — créés
- `src/Factory/UserFactory.php` — modifié (comptes vérifiés, état `unverified()`)
- `src/Controller/Security/` (`SecurityController`, `RegistrationController`, `ResetPasswordController`), `src/Controller/AccountController.php` — créés
- `src/Service/` (`EmailVerifier`, `RegistrationService`, `PasswordResetService`), `src/Exception/EmailDejaUtiliseException.php` — créés
- `src/Dto/RegistrationData.php`, `NewPasswordData.php`, `PasswordResetRequestData.php`, `src/Form/` — créés
- `templates/base.html.twig` — modifié
- `templates/security/`, `registration/`, `reset_password/`, `account/`, `emails/`, `form/` — créés
- `assets/styles/app.css` — modifié
- `migrations/Version20261202105655.php` — créé
- `tests/Functional/Security/` (`AideAuthentification`, `ConnexionTest`, `ControleAccesTest`, `InscriptionTest`, `MotDePasseOublieTest`, `LimitationInscriptionTest`, `LimitationMotDePasseOublieTest`, `LimitationRenvoiVerificationTest`, `HotesApprouvesTest`) — créés
- `tests/Integration/ChargementDiffereDesAssociationsTest.php`, `RafraichissementDesEntitesTest.php`, `InscriptionConcurrenteEtReinitialisationAtomiqueTest.php` — créés
- `tests/Unit/Entity/ProprietesReadonlyDesEntitesTest.php` — créé
- `docs/architecture/decisions/0005-readonly-et-hydratation-doctrine.md` — créé
- `docs/architecture/decisions/0001-identifiants-uuidv7.md`, `0003-snapshot-orderitem-immuable.md` — modifiés
- `docs/architecture/overview.md`, `docs/architecture/database-schema.md`, `docs/devops/docker-setup.md` — modifiés
- `PLAN.md`, `.claude/MEMORY.md` — modifiés
- `documentation-dev/2026-12-02_12-34_Etape-7-authentification.md` — créé

## Résumé des changements

- **Choix de l'utilisatrice :** confirmation de l'email par lien, limitation des tentatives, « se souvenir de moi », page « Mon compte », mot de passe oublié.
- **Connexion :**
  - `form_login` avec CSRF (`/connexion`), déconnexion en POST avec CSRF (`/deconnexion`) ;
  - `remember_me` 30 jours, signature liée au mot de passe ;
  - 5 tentatives par 15 min ;
  - rôles ROLE_ADMIN > ROLE_USER ; `^/admin` et `^/compte` protégés.
- **Inscription :**
  - DTO validé, mot de passe haché, email de vérification signé ;
  - un compte non vérifié peut se connecter et renvoyer le lien depuis « Mon compte » ;
  - une inscription concurrente produit une erreur de formulaire 422 au lieu d'une erreur 500.
- **Mot de passe oublié :** même réponse que le compte existe ou non ; réinitialisation dans une transaction, avec un jeton qui reste valide en cas d'échec.
- **Limiteurs :** inscription 5/h par IP, mot de passe oublié 5/15 min par IP, renvoi du lien de vérification 3/h par utilisateur ; réponse 429.
- **Sécurité HTTP :**
  - hôtes approuvés (`trusted_hosts`, nginx 444 pour tout autre hôte) : les liens des emails ne peuvent plus être détournés ;
  - en-têtes `X-Frame-Options`, `frame-ancestors`, `nosniff`, `Referrer-Policy` ;
  - versions serveur masquées.
- **ADR 0005 :** plus de `readonly` sur les propriétés Doctrine de type objet (identifiants, dates, associations), qui sont immuables par encapsulation ; `readonly` est réservé aux scalaires du snapshot `OrderItem`.
- **Tests :** 98 tests, 510 assertions.
- **Reportés avant la préproduction** (liste dans `MEMORY.md`) :
  - CSP complète et HSTS ;
  - `trusted_proxies` et stockage partagé des limiteurs ;
  - `APP_SECRET` dans le coffre de secrets ;
  - envoi asynchrone et temps constant pour le mot de passe oublié ;
  - limites des images et droits des fichiers.
- **Décision attendue :** l'inscription révèle qu'un email est déjà utilisé (B1). C'est à l'utilisatrice de trancher.

## Raison

Étape 7 de `PLAN.md` : authentification et contrôle d'accès. Elles sont indispensables avant le panier et la commande, puisque le compte est obligatoire pour commander.

## Vérification

`verificateur` : **OK**.
- **PHPUnit :** 98 tests et 510 assertions, tous verts, sans deprecation. `testeur` avait déjà lancé la suite deux fois de suite, sans fuite des compteurs des limiteurs.
- **Lints :** container, Twig (16 fichiers) et YAML (34 fichiers) : OK.
- **Base de données :**
  - `doctrine:schema:validate` OK en dev et en test ;
  - aucune migration en attente ;
  - la base de dev reste `app`, avec 3 utilisateurs.
- **HTTP :**
  - `/connexion`, `/inscription` et `/mot-de-passe-oublie` répondent 200 ;
  - `/compte` sans session redirige (302) vers `/connexion` ;
  - un hôte non approuvé voit sa connexion fermée ;
  - les en-têtes de sécurité sont présents, sans `X-Powered-By`.
- **Contrôles statiques :** `strict_types` partout, aucun `float`, aucun `\x27` restant.

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » et « À faire » mis à jour ;
- « Décisions » : authentification, limiteurs, hôtes et en-têtes, emails, inscription concurrente, ADR 0005 appliquée ;
- « Points ouverts » : point `default_uri` retiré (résolu par `DEFAULT_URI`), points images (B5) et droits (B6) précisés ; ajout des reports de préproduction, de la décision B1, de `IsGranted` sur le Dashboard et de l'option Foundry.

## Message de commit proposé

Quatre commits possibles, dans cet ordre :

```
fix: retirer readonly des identifiants et propriétés objet des entités (ADR 0001 amendé, ADR 0005)
```

```
feat: authentification (inscription avec vérification d'email, connexion avec limitation et « se souvenir de moi », mot de passe oublié, page Mon compte)
```

```
fix: bloquer l'empoisonnement de l'en-tête Host (trusted_hosts, nginx default_server), ajouter les en-têtes de sécurité et les limiteurs
```

```
test: tests fonctionnels de l'authentification et des protections (limiteurs, hôtes approuvés, inscription concurrente, réinitialisation atomique)
```

Ou un seul commit :

```
feat: authentification et protections de sécurité (étape 7, ADR 0005)
```
