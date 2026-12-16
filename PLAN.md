# Plan pour bien débuter

[Retour à l'accueil](README.md)

Feuille de route conseillée par Claude pour faire avancer le projet, de la stack Docker jusqu'à la préproduction.
Chaque étape indique l'agent à utiliser (voir `.claude/models.md`) et se termine par un passage de `verificateur`.

> **Méthode conseillée pour chaque étape**
> 1. Créer une branche dédiée (ex. : `feature/03-docker`) — Claude ne crée ni branche ni commit.
> 2. `/clear` avant de commencer : une étape = une conversation propre.
> 3. Pour une étape structurante, passer en mode plan (`Shift+Tab`) ou demander l'agent `architecte` avant de coder.
> 4. Terminer par `verificateur`, relire le `git diff`, puis committer soi-même.
> 5. Vérifier qu'une note a bien été ajoutée dans `documentation-dev/` et que `.claude/MEMORY.md` est à jour.

---

## Étape 0 — Décisions et préalables

Ces choix bloquent la suite du projet (modèle de données, fixtures, textes) : **à trancher avant l'étape 4**.

- [x] Choisir la **famille d'instruments** : instruments à clavier et à cordes frappées, **le piano**.
- [x] Remplacer le marqueur `[VOTRE CHOIX]` restant dans la section « Objectif » du `README.md`.
- [x] Définir le **public cible** : passionnés de musique et de piano.
- [x] Lister les **langues étrangères** de la future traduction : anglais et japonais.
- [x] Reporter ces décisions dans `.claude/MEMORY.md` (section « Décisions », fait le 2026-11-30).
- [x] Ajouter un `.gitattributes` (fins de ligne LF).
- [x] Mettre à jour le « Point de reprise » de `.claude/MEMORY.md` (fait le 2026-11-27, branche `feature/03-install-prerequis`).

## Étape 1 — Stack Docker de dev

**Agent :** `devops` (Sonnet)

- [x] `compose.yaml` avec les 5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit).
- [x] Dossier `docker/` : `Dockerfile` PHP (extensions `intl`, `pdo_mysql`, `gd` pour Liip, `zip`, Composer ; OPcache est intégré au cœur de PHP 8.5), configuration Nginx.
- [x] Volumes persistants pour la base, healthcheck MariaDB.
- [x] Ports : site `8000`, phpMyAdmin `8080`, Mailpit `8025`, MariaDB `127.0.0.1:3316` (3306 et 3307 occupés par des MySQL Windows).
- [x] Attention WSL : travailler dans le système de fichiers Linux (`/home/...`), pas dans `/mnt/c/...` (performances et droits).
- [x] Vérification : `docker compose up -d --build` puis `docker compose ps` (tous les services `healthy` / `running`) — OK le 2026-11-30.
- [x] Rédiger `docs/devops/docker-setup.md` — agent `redacteur-docs` (2026-12-02).

## Étape 2 — Squelette Symfony 7.4 LTS

**Agent :** `dev-symfony` (Sonnet)

- [x] Générer le squelette `--webapp` **dans le conteneur `php`** (Symfony 7.4.25, Doctrine ORM 3.8, AssetMapper, ux-turbo).
- [x] Configurer `.env` / `.env.local` : `DATABASE_URL` (MariaDB 11.4), `MAILER_DSN` (Mailpit) ; `APP_SECRET` uniquement dans `.env.local`.
- [x] Vérifier que `http://localhost:8000` affiche la page d'accueil Symfony (« Welcome to Symfony », 404 normal en dev sans route).
- [x] Ne jamais committer `.env.local` ni de secrets.

## Étape 3 — Installation des bundles

**Agent :** `dev-symfony` (Sonnet)

- [x] `vich/uploader-bundle`, `liip/imagine-bundle` (3.0 et 2.19, configuration manuelle : mapping `products`, filtres `product_thumb` / `product_card`)
- [x] `easycorp/easyadmin-bundle` (v5.10)
- [x] `symfony/ux-twig-component`, `symfony/ux-live-component`, `symfony/ux-turbo`
- [x] `symfony/workflow` (installé seulement, `order_process` à l'étape 9)
- [x] En `--dev` : `doctrine/doctrine-fixtures-bundle`, `zenstruck/foundry`
- [x] Lints : `lint:container`, `lint:twig`, `lint:yaml` (via `verificateur`) — OK le 2026-12-02.

## Étape 4 — Modèle de données

**Agents :** `architecte` (Opus) → `dev-symfony` → `migrations` → `verificateur`

- [x] Faire concevoir le schéma par `architecte` (et le documenter dans `docs/architecture/database-schema.md`) — ADR 0001 à 0004.
- [x] Entités : `User`, `Category` (décidée le 2026-12-02), `Product`, `Order`, `OrderItem`.
- [x] Règles à respecter (CLAUDE.md §4.1) :
  - UUIDv7 pour `Product`, `Order`, `User` ;
  - montants en **centimes (`int`)**, jamais de `float` ;
  - `imageFilename` en `VARCHAR(255)`, jamais de BLOB ;
  - `OrderItem` = snapshot immuable (`productName`, `productImage`, `unitPriceInCents`).
- [x] Enum `App\Enum\OrderStatus` (BackedEnum).
- [x] Migrations uniquement (`make:migration` + `doctrine:migrations:migrate`), jamais de `schema:update --force` — `Version20261202093723`, réversible.
- [x] Tests unitaires des entités (`testeur`, 20 tests) et `verificateur` OK — 2026-12-02.

## Étape 5 — Données de démo

**Agent :** `testeur` (Sonnet) — propriétaire des factories / stories Foundry

- [x] Factories Foundry (`Category`, `Product`, `User`), avec des données réalistes de pianos à queue (marques fictives). Pas de factory `Order` / `OrderItem` : commandes de démo reportées à l'étape 9 (workflow).
- [x] Story de démo + `doctrine:fixtures:load -n` (1 catégorie « Pianos à queue », 12 produits, comptes `admin@example.com`, `client1@` et `client2@example.com`, mot de passe de dev `password`).
- [x] Images de démo générées avec GD dans `public/uploads/products/` (miniatures Liip vérifiées) — `verificateur` OK le 2026-12-02.
- [x] Activer `tests/Integration/AppStoryTest.php` une fois la base de test `app_test` accessible (droits MariaDB, agent `devops`) — fait le 2026-12-02.

## Étape 6 — Catalogue (front public)

**Agent :** `dev-symfony` (Sonnet)

- [x] Layout Twig de base (AssetMapper, zéro Node.js) — site « Maison Clavier », CSS maison (choix de l'utilisatrice), aucun CDN.
- [x] Liste des produits (`/`, actifs, paginée), page détail (`/piano/{uuid}`, 404 si inactif), miniatures LiipImagine (`product_card`, `product_detail`).
- [x] Contrôleurs maigres : la logique va dans des services / repositories (`ProductRepository`, filtre Twig `prix`).
- [x] Base de test `app_test` (droits MariaDB, `devops`) et tests fonctionnels du catalogue (`testeur`) — 46 tests, 2026-12-02.

## Étape 7 — Authentification

**Agents :** `dev-symfony` → `auditeur-securite` (Opus)

- [x] Inscription (vérification d'email), connexion (« se souvenir de moi », limitation des tentatives), déconnexion, rôles `ROLE_USER` / `ROLE_ADMIN`, mot de passe oublié, page « Mon compte ».
- [x] Protection CSRF, hachage des mots de passe, contrôle d'accès, limiteurs, hôtes approuvés, en-têtes de sécurité — audit `auditeur-securite` traité (reste : points de préproduction dans `MEMORY.md`) ; 98 tests, `verificateur` OK le 2026-12-02.

## Étape 8 — Panier (Symfony UX Live)

**Agents :** `architecte` (si besoin) → `dev-symfony` → `testeur`

- [x] `App\Service\CartService` (session, paires `[productUuid => quantity]`, plafonné au stock, sans session pour un simple visiteur).
- [x] `AddToCartButtonComponent`, `CartLiveComponent` (page `/panier`) et `CartCounterComponent` (en-tête), `#[AsLiveComponent]`, **aucun `fetch()` manuel**.
- [x] Tests du `CartService`, des composants Live et des parcours (dont la survie du panier à la connexion) — 136 tests, `verificateur` OK le 2026-12-02.

## Étape 9 — Commande et workflow `order_process`

**Agents :** `architecte` (Opus) → `dev-symfony` → `testeur`

- [x] `state_machine` `order_process` : `cart` → `pending_payment` → `paid` → `shipped` (+ `cancelled`, `refunded`) — ADR 0006 acceptée (choix de l'utilisatrice).
- [x] Création de la commande depuis le panier (`CheckoutService`), avec snapshot des `OrderItem`, dans une transaction ; récapitulatif, historique et détail protégés par `OrderVoter`.
- [x] Interdiction de `$order->setStatus(...)` direct : uniquement des transitions (test d'architecture).
- [x] Vérifier avec `workflow:dump order_process` — commandes de démo créées par le workflow ; 237 tests, `verificateur` OK le 2026-12-02.

## Étape 10 — Paiement factice

**Agents :** `dev-symfony` → `testeur` → `auditeur-securite`

- [x] `PaymentGatewayInterface` + implémentation factice (`FakePaymentGateway`, routes conditionnées par `PAYMENT_GATEWAY`).
- [x] `FakePaymentController` avec 3 boutons : Succès (`pay`), Échec (flash + retour à la page de paiement : la commande existe déjà en `pending_payment` et le panier est vidé), Abandon (`cancelled`) ; connexion complète exigée.
- [x] `EventSubscriber` sur `workflow.order_process.completed.pay` : décrémentation atomique du stock + email de confirmation (visible dans Mailpit) ; produit retiré non payable.
- [x] Tests fonctionnels des 3 scénarios (et stock insuffisant, CSRF, accès) — 282 tests, `verificateur` OK le 2026-12-03.

## Étape 11 — Back-office EasyAdmin

**Agent :** `admin-crud` (Haiku), `dev-symfony` si logique métier

- [x] Dashboard + CRUD `Product` (upload d'image via Vich), `User`, `Order` (lecture seule + transitions de workflow) — 2026-12-04, ADR 0007.
- [x] Accès réservé à `ROLE_ADMIN` (et à une connexion complète) — audit `auditeur-securite` traité ; 502 tests, `verificateur` OK le 2026-12-04.

## Étape 12 — Qualité, sécurité et documentation

**Agents :** `testeur`, `auditeur-securite`, `redacteur-docs`

- [x] Couverture de tests sur les parties critiques (panier, commande, paiement, stock) — analyse et 9 tests ajoutés (dernière unité disputée, borne de stock, second paiement, rollback, échec d'email…) ; pcov installé en dev (2026-12-04).
- [x] Audit de sécurité complet (uploads, CSRF, contrôle d'accès, secrets) — 0 critique ; corrigés : inscription à réponse neutre et limitée, garde des fixtures, proxies configurables, ports de dev sur 127.0.0.1, CSP en Report-Only par nonce (ADR 0008) ; reports listés à l'étape 13 (2026-12-04).
- [x] Tenir à jour `docs/architecture/overview.md` et `docs/devops/docker-setup.md`, rédiger les ADR dans `docs/architecture/decisions/` — ADR 0008, documentation à jour (2026-12-04).
- [x] Optionnel : ajouter PHPStan et PHP-CS-Fixer — PHPStan niveau 6 (0 erreur, sans baseline) et PHP-CS-Fixer (règles Symfony), lancés par `verificateur` ; 554 tests, `verificateur` OK le 2026-12-04.
- [x] Hors plan, à la demande de l'utilisatrice : images de démo en 3D, son des pianos au survol, clavier jouable de 4 octaves sur la page détail (2026-12-04).
- [ ] Contrôle de la CSP dans le navigateur (aucune violation attendue sur le site public, violations du back-office à relever pour l'étape 13) — par l'utilisatrice.

## Étape 13 — CI et préproduction

**Agents :** `auditeur-securite` → `devops` → `verificateur`

- [x] GitHub Actions : installation, lints, PHPStan (après `cache:warmup`), PHP-CS-Fixer (`--dry-run`), `importmap:audit` et `composer audit`, migrations sur une base de test, PHPUnit (couverture pcov) à chaque push / pull request — workflow écrit, audité et corrigé (`8f8083c`, `docs/devops/github-actions.md`) ; vert sur push, pull request et `main` (PR #14 fusionnée le 2026-12-08). Réglages GitHub (protection de `main`) : à faire par l'utilisatrice.
- [x] Préparation de la préproduction sans VPS (ADR 0009, amendée le 2026-12-07 ; `docs/devops/vps-preprod.md`), avec les reports de l'audit de l'étape 12 — `verificateur` OK le 2026-12-07 (613 tests) :
  - [x] IP réelle et schéma : nginx termine TLS et parle FastCGI directement, `TRUSTED_PROXIES` vide, limiteurs et sessions partagés dans `var/share` ;
  - [x] environnement verrouillé : `APP_ENV=prod`, `APP_DEBUG=0` imposés par `compose.prod.yaml` et l'entrypoint, `composer install --no-dev`, premier administrateur par `app:admin:creer`, liste de contrôle ;
  - [x] `php.ini` de production (étape `prod` du `Dockerfile` à la racine, sans pcov) ;
  - [x] CSP bloquante (pas de `style-src-attr`, nonce de style pour Turbo), HSTS, `Permissions-Policy`, COOP ;
  - [x] umask 0022, jetons hors des journaux, emails asynchrones (worker Messenger), images épinglées par digest ;
  - [x] limites de la démo : 10 commandes et 20 paiements par heure et par compte, 2 exemplaires par ligne, quota de 3 exemplaires payés par compte et par 24 h, stock remis toutes les heures, bandeau et `noindex`, purge des comptes non confirmés à 7 jours ;
  - [x] image publiée sur GHCR par la CI (job `image`, après fusion dans `main`), construite et contrôlée sur chaque pull request (job `image-pr`) ; scripts de déploiement, sauvegarde (restic) et restauration ; audit de sécurité A8 corrigé.
- [x] Mentions légales et page d'information sur les données personnelles (Laetitia Braun, droit belge ; hébergeur par `HEBERGEUR_NOM`/`HEBERGEUR_ADRESSE`) — 2026-12-08.
- [x] Image vérifiée le 2026-12-08 : `ghcr.io/laetitiabraun/symclaude:php-<sha>` et `nginx-<sha>` (SHA de `main`), paquet et dépôt publics, téléchargeables sans authentification, étiquettes OCI de la source et de la révision, `APP_ENV=prod`, sans dépendances de dev.

**Étape 13 validée le 2026-12-08** (sans serveur). La mise en service sur VPS est reportée dans « Plus tard ».

## Étape 14 — Traduction (anglais et japonais)

**Agents :** `architecte` → `dev-symfony` → `testeur` → `verificateur` (+ `redacteur-docs`)

- [x] ADR 0010 : conception de l'internationalisation (Symfony Translation) — acceptée le 2026-12-08 (toutes les recommandations du § 9 retenues).
- [x] Mise en œuvre, tests et documentation (lots de l'ADR 0010 § 6, chacun `dev-symfony` → `testeur` → `verificateur`), faits du 2026-12-08 au 2026-12-10 ; PR #23 fusionnée dans `main` le 2026-12-11 :
  - [x] Lot 1 — Socle de langue : `enabled_locales`, enum `Langue`, routes localisées (`/en/`, `/ja/`, admin et `/csp-rapport` exclus), route Live localisée, `access_control` (regex par préfixe, `RegleLangueTest`) et `LimitesDeDemoSubscriber` (inchangé : `_route` est canonique, ADR 0010 amendement 1) sous chaque préfixe, `<html lang>`, sélecteur, `hreflang`, locale des pages d'erreur ; puis `auditeur-securite`. Fait le 2026-12-08 (707 tests verts).
  - [x] Lot 2 — Extraction du français : clés (`messages`, `validators`, `emails`), gabarits, flashes, exceptions en `TranslatableMessage`, `OrderStatus` traduisible, valeurs Stimulus ; test `AucunTexteEnDurTest`.
  - [x] Lot 3 — Anglais et japonais : fichiers `en`/`ja`, typographie japonaise, filtre `prix` et dates par langue (`twig/intl-extra`), noms de notes ; `TraductionsCompletesTest`, `lint:translations` et `debug:translation --only-missing` (aussi en CI).
  - [x] Lot 4 — Contenu et commandes : migration (colonnes `*_en`/`*_ja`, `customer_order.locale`), snapshot dans la langue de la commande, onglets EasyAdmin, démo traduite, emails de commande par `LocaleSwitcher`.
  - [x] Lot 5 — Pages légales et détection : gabarits légaux par langue, cookie `langue`, redirection de l'accueil selon `Accept-Language`, documentation (`redacteur-docs`).
- [ ] Contrôle dans le navigateur par l'utilisatrice : sélecteur de langue, CSP, polices japonaises, onglets EasyAdmin.

## Étape 15 — Pianos droits et filtre par catégorie

**Agents :** `architecte` → `dev-symfony` → `migrations` → `testeur` → `verificateur` (+ `redacteur-docs`)

- [x] [ADR 0011](docs/architecture/decisions/0011-pianos-droits-et-filtre-par-categorie.md) : pianos droits, filtre par catégorie, image et son du piano droit, démo — acceptée le 2026-12-11 (toutes les recommandations du § 12 retenues).
- [x] Mise en œuvre, tests et documentation (lots de l'ADR 0011 § 11, chacun suivi de `verificateur` ; pas d'audit de sécurité obligatoire), faits les 2026-12-11 et 2026-12-12 ; PR #26 fusionnée dans `main` le 2026-12-12 (991 tests verts, CI verte, image GHCR publiée) :
  - [x] Lot 1 — Catégorie et filtre : enum `FormeDePiano`, `Category::$forme` et `$slug` (migration, slug `pianos-a-queue` sur la catégorie existante), filtre `/?categorie=<slug>` validé par `CatalogueQuery` (inconnu → 404, sans piano actif → 200 avec message), liens simples avec `aria-current` masqués s'il n'y a qu'une catégorie, `LangueExtension` (paramètre `categorie` gardé), textes généralisés fr/en/ja (titre « Maison Clavier — Pianos à queue et pianos droits », texte alternatif « Piano {nom} »), lien de retour vers la catégorie sur la fiche, forme et slug (verrouillé en modification) dans le back-office des catégories ; `dev-symfony` → `migrations` → `testeur`. Fait le 2026-12-11.
  - [x] Lot 2 — Image du piano droit : empreintes de non-régression des pianos à queue relevées **avant** l'extraction du code commun, `DessinPianoDroit`, paramètre `forme` de `generate()` ; contrôle visuel par l'utilisatrice. Fait et validé le 2026-12-12.
  - [x] Lot 3 — Son : `VoixDePiano` (bornes et défaut par forme), fonction Twig, `piano.js` (résonance plus courte, attaque plus directe), survol et clavier jouable ; écoute par l'utilisatrice. Fait le 2026-12-12.
  - [x] Lot 4 — Démo et documentation : 12 pianos droits (rangs 12 à 23, UUID des pianos à queue figés par test), deuxième catégorie, `InstallateurDeDemo`, `AppStory`, rechargement de la démo en dev ; puis `redacteur-docs` (schéma, vue d'ensemble, `vps-preprod.md` : relancer `app:demo:installer`). Fait le 2026-12-12 ; nelmio/security-bundle 3.9.1 au passage (avis du 2026-12-08).
- [ ] Contrôle visuel et écoute des pianos droits, relecture de l'anglais des nouveaux textes — par l'utilisatrice ; en préproduction, `app:demo:installer` après le déploiement.

## Étape 16 — Expédition simulée, remboursement et emails à la cliente

**Agents :** `architecte` → `dev-symfony` → `migrations` → `testeur` → `auditeur-securite` (court, après le lot 3) → `verificateur` (+ `redacteur-docs`)

- [x] [ADR 0012](docs/architecture/decisions/0012-expedition-simulee-et-remboursement.md) : expédition simulée, remboursement par la passerelle, emails à la cliente, annulation par la cliente, expiration des commandes en attente de paiement — acceptée le 2026-12-13 (toutes les recommandations du § 13 retenues, expiration au bout de 24 heures).
- [x] Mise en œuvre, tests et documentation (lots de l'ADR 0012 § 11, chacun suivi de `verificateur` ; audit de sécurité court après le lot 3) :
  - [x] Lot 1 (2026-12-13) — Données d'expédition, motifs et remboursement par la passerelle : enums `Transporteur` et `MotifAnnulation`, contexte d'`OrderTransitioner` lu par `setMarking()` (données posées une seule fois), `GenerateurNumeroSuivi` (`PN-XXXX-XXXX-XXXX`, « Transports Pianissimo »), `PaymentGatewayInterface::refund()` et `FakePaymentGateway::refund()` (total seulement), `OrderRefundService` et `RefundOutcome`, motif passé par tous les appelants de `cancel`, `OrderFactory`, back-office (service de remboursement, champs du détail, textes de confirmation) ; `dev-symfony` → `migrations` (une migration, colonnes nullables sur `customer_order`) → `testeur`.
  - [x] Lot 2 (2026-12-13) — Emails à la cliente : `OrderStatusMailer` (code commun extrait d'`OrderConfirmationMailer`), `OrderStatusEmailSubscriber`, emails d'expédition, de remboursement et d'annulation (administration, rupture de stock, expiration ; aucun quand la cliente annule elle-même), dans la langue de la commande, clés `emails` fr/en/ja ; `testeur` ; contrôle dans Mailpit par l'utilisatrice.
  - [x] Lot 3 (2026-12-13, audit court compris : journaux sans données personnelles, jeton CSRF absent traité comme faux) — « Mon compte » : chronologie du détail (passée, payée, expédiée avec suivi et livraison estimée à + 5 jours, remboursée, annulée avec motif), annulation par la cliente d'une commande en attente de paiement (route, voteur, CSRF, flash), textes `messages` fr/en/ja ; `testeur` → `auditeur-securite` (court) → `dev-symfony` si besoin.
  - [x] Lot 4 (2026-12-13, avec `app:messenger:purger-echecs`, 30 jours) — Commandes console et documentation : `app:commandes:expirer` (24 heures, `COMMANDES_EXPIRATION_HEURES`), `app:demo:expedier-commandes` (commandes payées depuis plus de 15 minutes), `scripts/crontab.exemple` ; `testeur` ; puis `redacteur-docs` (schéma, vue d'ensemble, `vps-preprod.md`, README si besoin).
- [ ] Contrôle par l'utilisatrice : emails dans Mailpit (trois langues), « Mon compte », relecture de l'anglais des nouveaux textes ; en préproduction, nouvelles lignes de la crontab.

## Étape 17 — Passerelle Stripe en mode test

**Agents :** `architecte` → `dev-symfony` → `migrations` → `testeur` → `auditeur-securite` (obligatoire après le lot 2, court après le lot 4) → `verificateur` (+ `redacteur-docs`)

Préalable côté utilisatrice : un compte Stripe en mode test (aucune activation requise) ; les clés (`rk_test_…` ou `sk_test_…`, `whsec_…`) sont saisies par elle dans `.env.local` ou `secrets.env`, jamais dans le dépôt ni dans un échange avec Claude.

- [x] [ADR 0013](docs/architecture/decisions/0013-passerelle-stripe-mode-test.md) : Stripe Checkout hébergé, capture manuelle, webhook par `symfony/webhook`, remboursement réel, bascule par `PAYMENT_GATEWAY` — acceptée le 2026-12-14 (toutes les recommandations du § 14 ; compte Stripe, Stripe sur la démo publique et pages légales restent ouverts).
- [x] Mise en œuvre, tests et documentation (lots de l'ADR 0013 § 12, chacun suivi de `verificateur`) :
  - [x] Lot 1 (2026-12-14) — Socle et démarrage du paiement : enum `Passerelle`, `PaiementAutorise`, composite `PasserelleDePaiement` (passerelle active pour le paiement, passerelle de la commande pour le remboursement) et liste blanche des redirections (B4), `PaiementIndisponibleException`, bouton « Payer » en POST (`app_commande_payer` : CSRF, quota, limiteur) à la place du lien calculé à l'affichage, client `stripe.client` et `StripeApi`, `StripePaymentGateway::startPayment()` (Checkout, capture manuelle, langue de la commande, UUID en seule métadonnée, plafond), refus des clés `live`, pages de retour et d'interruption, CSP `form-action`, textes fr/en/ja ; `dev-symfony` → `migrations` (`payment_gateway`, `payment_reference` sur `customer_order`) → `testeur`.
  - [x] Lot 2 (2026-12-14) — Webhook et paiement : `symfony/webhook` + `symfony/remote-event`, route `/webhook/stripe` (hors préfixe de langue, pare-feu sans état, limiteur par IP, nginx), parseur maison (signature, tolérance de 300 s, `livemode`, minimisation), traitement de `checkout.session.completed` (relecture du PaymentIntent, contrôle du montant et de la devise, `pay` sous le verrou, capture dans la transaction, libération de l'autorisation sinon), Messenger asynchrone en préproduction, réconciliation de la page de retour (si retenue) ; `testeur` → `auditeur-securite` → `dev-symfony` si besoin.
  - [x] Lot 3 (2026-12-14) — Remboursement réel (**préalable à toute activation de `PAYMENT_GATEWAY=stripe` en préproduction** : avant ce lot, une commande payée par Stripe ne peut pas être remboursée — audit du lot 2, B2) : `StripePaymentGateway::refund()` (clé d'idempotence `refund-<uuid>`, délai court), remboursement par la passerelle qui a encaissé, échec de remboursement journalisé, textes conditionnels du back-office et de l'email ; `testeur`.
  - [x] Lot 4 (2026-12-14) — Outillage, préproduction et documentation : Stripe CLI (profil Compose `stripe`), `compose.prod.yaml` (`PAYMENT_GATEWAY` lu dans `deploiement.env`, `fake` par défaut), entrypoint, `secrets.env.exemple`, bandeau et pages légales (Stripe comme sous-traitant si actif, trois langues), `vps-preprod.md`, `docker-setup.md`, schéma et vue d'ensemble ; `auditeur-securite` (court) → `redacteur-docs`.
- [ ] Parcours manuel en mode test par l'utilisatrice (carte acceptée, refusée, 3-D Secure, remboursement, rupture de stock), relecture de l'anglais des nouveaux textes.

## Étape 18 — Design, page de contact et animations

**Agents :** session principale → `dev-symfony` → `testeur` + `auditeur-securite` → `dev-symfony` → `verificateur`

- [x] Nouveau design et pied de page enrichi (2026-12-14 et 2026-12-16).
- [x] Page `/contact` en trois langues, tests, audit et corrections (2026-12-16).
- [x] Animations et survols discrets (2026-12-16).
- [x] Mise à jour de sécurité de Symfony (7.4.27) et d'EasyAdmin (5.11.2), dans la même branche (2026-12-16).
- [ ] Contrôle par l'utilisatrice : animations, page de contact, textes anglais et données personnelles ; puis PR vers `main`.

## Plus tard

- [ ] Mise en service de la préproduction sur VPS (serveur, domaine, fournisseur SMTP), commandes lancées par l'utilisatrice selon `docs/devops/vps-preprod.md` (reportée de l'étape 13) ; activation éventuelle de Stripe en mode test sur la démo publique (étape 17, ADR 0013 § 9).
- [ ] Production.

---

## Conseils d'utilisation de Claude Code

- **Une étape = une branche = une conversation.** `/clear` entre deux tâches pour économiser le contexte.
- **Planifier avant de coder** pour les étapes 4, 8, 9 et 10 : mode plan ou agent `architecte`.
- **Toujours relire le `git diff`** avant de committer : Claude ne committe jamais.
- **Toutes les commandes passent par le conteneur** : `docker compose exec php ...`.
- **Ne pas inventer** ce qui n'est pas décidé (ex. : catégories ou types de pianos) : le noter dans `MEMORY.md` dès que c'est tranché.
- **`/code-review`** avant chaque pull request, **`/context`** si une session devient lente.
