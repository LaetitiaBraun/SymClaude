# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-03 11:48** — Branche `feature/10/paiement-fin`. Étapes 0 à 10 de `PLAN.md` terminées. Le début de l'étape 10 est sur `main` (PR #2, `8db1cdf`) ; la fin (tests, audit, corrections) est sur `feature/10/paiement-fin`, **vérifiée (282/282) mais non committée** : message proposé dans `documentation-dev/2026-12-03_11-48_Etape-10-paiement-factice.md`.
  - **La suite dure environ 3 min** : `timeout 540` pour la commande, `timeout: 600000` pour l'outil Bash, et ne jamais lancer deux suites en parallèle sur `app_test` (recréée automatiquement par `ResetDatabase` si elle manque).
  - Recharger la démo : `docker compose exec php php bin/console doctrine:fixtures:load -n` (vide aussi `public/uploads/products/`). `APP_SECRET` dans `.env.local` (non versionné : à régénérer sur un autre poste avec `openssl rand -hex 32`). Stack : `docker compose up -d` depuis WSL ; arrêt propre : `docker compose stop` (procédure : `docs/devops/docker-setup.md`).
  - **Prochaine étape :** étape 11 (back-office EasyAdmin) ; y traiter B5 (stock écrasé par l'ORM), la taille des images et `#[IsGranted('ROLE_ADMIN')]` sur le `DashboardController`.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-11-30)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry) — agent `dev-symfony` (2026-12-02)
- [x] Rédiger `docs/devops/docker-setup.md` — agent `redacteur-docs` (2026-12-02)
- [x] Rédiger `docs/architecture/overview.md` — agent `redacteur-docs` (2026-12-02) ; à tenir à jour à chaque étape (badges « En place » / « Prévu »)
- [x] Modèle de données (étape 4) : entités, migration, tests — `architecte` → `dev-symfony` → `migrations` → `testeur` → `verificateur` (2026-12-02)
- [x] Données de démo (étape 5) — `testeur` → `verificateur` (2026-12-02)
- [x] Base de test `app_test` : droits MariaDB pour `app` (script d'init `docker/mariadb/init/` + `GRANT` manuel sur le volume existant) — agent `devops` ; test de la story réactivé (2026-12-02)
- [x] Catalogue public (étape 6) — `dev-symfony` → `testeur` → `verificateur` (2026-12-02)
- [x] Authentification (étape 7) — `dev-symfony` → `migrations` → `testeur` + `auditeur-securite` → `debogueur` + `devops` → `architecte` (ADR 0005) → `dev-symfony` → `testeur` → `verificateur` (2026-12-02)
- [x] Identité visuelle « univers piano » et images de démo en silhouettes — session principale, `testeur` → `verificateur` (2026-12-02)
- [x] Panier (étape 8) — `dev-symfony` → `testeur` → `verificateur` (2026-12-02)
- [x] Commande et workflow (étape 9) — `architecte` (ADR 0006) → `dev-symfony` → `testeur` → `verificateur` (2026-12-02)
- [x] Paiement factice (étape 10) — `dev-symfony` → `testeur` → `auditeur-securite` → `dev-symfony` → `verificateur` (2026-12-03)
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Famille d'instruments : instruments à clavier et à cordes frappées, **le piano** ; public cible : passionnés de musique et de piano ; langues de la future traduction : anglais et japonais (source : `README.md`, 2026-11-30).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Stack Docker (2026-11-30) : projet Compose `ecommerce-sandbox` ; MariaDB exposée sur `127.0.0.1:3316` (`DB_PORT`) car 3306/3307 sont occupés par des MySQL Windows ; aucun `.env` pour Compose, valeurs de dev par défaut `${VAR:-défaut}` dans `compose.yaml` (surcharge : `docker compose --env-file .env.local`) ; `DATABASE_URL` et `MAILER_DSN` injectés comme variables d'environnement du conteneur php ; conteneur php sous l'utilisateur `app` (UID/GID via `HOST_UID`/`HOST_GID`, défaut 1000) ; volume `database_data` (jamais de `down -v` sans prévenir).
- Outillage Claude : l'outil Bash tourne côté Windows (chemin UNC) ; lancer les commandes Docker via `wsl.exe -d Ubuntu -- bash -c 'cd ~/TP-WEB2026-Symfony-With-Claude && ...'` (2026-11-30).
- Squelette Symfony (2026-11-30) : recettes Docker Flex désactivées (`extra.symfony.docker: false` dans `composer.json`) pour protéger `compose.yaml` ; `composer.json` exige `php >=8.5` ; `.env` contient les valeurs de dev non sensibles (`DATABASE_URL` MariaDB, `MAILER_DSN` Mailpit) et `APP_SECRET=` vide ; le secret réel est dans `.env.local` (ignoré, à régénérer sur chaque poste) ; pas de `.env.dev`.
- `strict_types` : exception pour les fichiers régénérés automatiquement par Symfony (`config/reference.php`), qui perdent toute modification manuelle ; règle notée dans `CLAUDE.md` §2.2 (2026-11-30).
- `.claude/settings.local.json` ignoré par git (autorisations propres au poste) (2026-11-30).
- Bundles (2026-12-02) : les recettes `recipes-contrib` ne sont pas activées, donc Vich et Liip sont enregistrés dans `config/bundles.php` et configurés à la main (`vich_uploader.yaml` : mapping `products` ; `liip_imagine.yaml` : driver `gd`, filtres `product_thumb` 150×150 et `product_card` 400×300, cache dans `public/media/cache`). Le contenu de `public/uploads/` est ignoré par git, sauf `public/uploads/products/.gitkeep`.
- `CONVERSATION.md` est versionné (journal des échanges utilisateur/Claude, tenu par l'utilisateur) (2026-11-30).
- Modèle de données de l'étape 4 : schéma dans `docs/architecture/database-schema.md` ; entités `User` (table `app_user`), `Category`, `Product`, `Order` (table `customer_order`), `OrderItem` ; dates `DateTimeImmutable` via `Clock::get()->now()` (2026-12-02).
- Identifiants : UUIDv7 pour **toutes** les entités (Category et OrderItem compris), créés dans le constructeur, propriété `private Uuid $id` **sans `readonly`** ni setter (immuable par encapsulation ; `readonly` cassait le chargement en différé avec les objets paresseux natifs de Doctrine sous PHP 8.5), `BINARY(16)` sur MariaDB — ADR 0001 amendée (2026-12-02).
- Workflow `order_process` : colonne `status` `VARCHAR(32)` `enumType: OrderStatus` ; `MethodMarkingStore` natif (gère les BackedEnum en 7.4) via `getMarking()`/`setMarking(OrderStatus, array)` `@internal`, lecture par `getStatus()`, **aucun `setStatus()`** ; `Order` créée à la validation du panier, à l'état `cart`, puis passée à `pending_payment` dans la même transaction — ADR 0002 (2026-12-02).
- `OrderItem` : créé seulement par `Order::addItem()`, propriétés scalaires du snapshot `readonly` (identifiant et associations immuables par encapsulation, ADR 0005), aucun setter ; lien `product` nullable `SET NULL` ; total de ligne calculé, total de commande stocké — ADR 0003 (2026-12-02).
- Catégories : entité `Category` (nom unique) gérée en back-office, `Product.category` obligatoire `RESTRICT` ; retrait d'un produit par `active = false` plutôt que suppression — ADR 0004 (2026-12-02).
- Données de démo (2026-12-02, choix de l'utilisatrice) : **une seule catégorie, « Pianos à queue »** ; images **générées avec GD** (pas de téléchargement) ; marques fictives ; comptes de dev `admin@example.com` (ROLE_ADMIN), `client1@example.com`, `client2@example.com`, mot de passe `password` (dev uniquement). Technique : Vich n'accepte hors HTTP qu'un `ReplacingFile` (un `File` simple est ignoré) ; `AppFixtures` appelle `AppStory::load()` car `#[AsFixture]` ne joue qu'avec `--group` ; la story vide `public/uploads/products/` (sauf `.gitkeep`) en dev ; pas de commandes de démo avant le workflow (étape 9).
- Catalogue (2026-12-02) : nom du site **« Maison Clavier »** (validé par l'utilisatrice) ; **CSS maison** sans framework ni CDN (choix de l'utilisatrice) ; liste sur `/` (`app_catalogue`, produits actifs triés par nom, 12 par page, `page` validée par le DTO `CatalogueQuery`, 404 hors bornes) ; détail `/piano/{uuid}` (`app_piano_detail`, `MapEntity` + `findActiveById`, 404 si inactif) ; filtre Liip `product_detail` 900×675 ; filtre Twig `prix` en calcul entier.
- Base de test (2026-12-02) : `app_test` (suffixe Doctrine `_test`), droits `app_test%` donnés à `app` par `docker/mariadb/init/01-test-database.sh` (volume vierge) ou `GRANT` manuel (volume existant). Avant de lancer des tests destructifs, vérifier que `SELECT DATABASE()` en `--env=test` renvoie `app_test`. Tests fonctionnels Foundry : appeler `static::createClient()` **avant** toute factory.
- Vérifications par agent (2026-12-02) : préfixer les commandes Docker par `timeout` et interdire les commandes en arrière-plan ou interactives (une vérification est restée bloquée sans compte rendu).
- Choix de l'utilisatrice pour le modèle (2026-12-02) : classement par entité `Category` (plutôt qu'enum ou rien) ; **compte obligatoire** pour commander (`Order.user` NOT NULL) ; **pas d'adresse de livraison** pour l'instant (avec l'expédition, « Plus tard ») ; **pas de caractéristiques supplémentaires** sur `Product` (marque, modèle, dimensions : dans la description).
- Entités et `readonly` (2026-12-02) : jamais de `readonly` sur une propriété Doctrine de type objet (identifiant, date, association) — `refresh()` et le chargement en différé échouent (`ReadonlyAccessor` compare par `!==`) ; immuabilité par encapsulation, sans setter ; `readonly` réservé aux scalaires (snapshot `OrderItem`). Appliqué par `dev-symfony` (test d'architecture `ProprietesReadonlyDesEntitesTest` et test d'intégration `refresh()`) — ADR 0005.
- Authentification (étape 7, 2026-12-02 ; choix de l'utilisatrice : lien de confirmation par email, limitation des tentatives, « se souvenir de moi », page « Mon compte », mot de passe oublié) : `symfonycasts/verify-email-bundle` + `reset-password-bundle` ; `form_login` CSRF sur `/connexion`, déconnexion POST + CSRF ; `remember_me` 30 jours ; `login_throttling` 5/15 min ; `role_hierarchy` ADMIN > USER ; `access_control` `^/admin`, `^/compte`. Un compte non vérifié peut se connecter (renvoi du lien depuis « Mon compte »).
- Limiteurs (2026-12-02) : `rate_limiter.yaml`, `sliding_window` — `inscription` 5/h par IP (les formulaires invalides ne comptent pas), `mot_de_passe_oublie` 5/15 min par IP (réponse identique email connu ou non), `verification_email` 3/h par utilisateur ; réponse 429. En test, le cache `cache.rate_limiter` (disque) est vidé par le `#[Before]` du trait `AideAuthentification` (un cache en mémoire ne marche pas : le noyau redémarre entre les requêtes).
- Hôtes et en-têtes (2026-12-02) : `framework.trusted_hosts` via `SYMFONY_TRUSTED_HOSTS` (`.env`) + `default_server` nginx `return 444` (empoisonnement de l'en-tête Host, liens des emails) ; `server_tokens off`, `expose_php = Off` ; `docker/nginx/security-headers.conf` (`X-Frame-Options`, `frame-ancestors`, `nosniff`, `Referrer-Policy`).
- Emails (2026-12-02) : `SendEmailMessage` routé en `sync` en dev et test ; expéditeur `Maison Clavier <no-reply@maison-clavier.example>` ; `DEFAULT_URI=http://localhost:8000` (URL absolues hors HTTP) ; `default_locale: fr`.
- Identité visuelle révisée (2026-12-03, demande de l'utilisatrice : « plus épuré, plus classe, bords arrondis », modes clair et sombre) : remplace « l'intérieur du piano » ci-dessous pour l'en-tête, la palette et les boutons. Mode du système par défaut, bouton lune/soleil dans l'en-tête (`theme_controller.js`, `data-theme` sur `<html>`, `localStorage` clé `theme`, script en ligne anti-flash dans `base.html.twig`) ; couleurs en `light-dark()` ; clair perle/blanc/laque/feutre, sombre laque/ivoire/laiton ; Palatino pour titres et prix, linéale système pour le texte ; en-tête en barre fine + bande de clavier ; arrondis 20/14/10px, boutons en pilule. Fiche : `documentation-dev/2026-12-03_12-00_Design-epure-modes-clair-sombre.md`.
- Identité visuelle (2026-12-02, demande de l'utilisatrice) : « l'intérieur du piano ».
  - En-tête : cylindre laqué avec le nom doré, bande de feutre rouge, clavier en CSS pur (`.keyboard`, décoratif).
  - Palette : épicéa (fond), ivoire, laque, feutre (liens et focus), bronze du cadre (dorures).
  - Police : Palatino (pile système, aucune police distante).
  - Catalogue en programme de concert (points de conduite entre nom et prix).
  - Boutons en touches noires qui s'enfoncent.
  - Pas d'étiquettes en majuscules ni de pastilles.
  - Fiche : `documentation-dev/2026-12-02_13-22_Design-univers-piano.md`.
- Images de démo (2026-12-02, choix de l'utilisatrice) : silhouettes de piano à queue vu de dessus, dessinées avec GD par `ProductImageGenerator::generate(int $lengthCm, string $finish)`.
  - Longueur proportionnelle à la longueur réelle, couleur de caisse selon la finition.
  - Claviers alignés à 85 % de la hauteur.
  - Fond épicéa, aucun texte.
- Identifiants de démo stables (2026-12-02, suite à une 404 sur un lien périmé après un rechargement des fixtures).
  - `IdentifiantDeDemo::uuidV7($cle, $rang)` (src/DataFixtures) calcule des UUIDv7 déterministes : 2026-01-01 + 1 s par rang, partie aléatoire issue du SHA-256 de la clé.
  - `AppStory` les force avec `Zenstruck\Foundry\force()` pour les 12 pianos (clé : le nom) et les 4 commandes de client1.
  - Les entités ne changent pas : identifiants aléatoires hors démo.
  - Les URL de la démo survivent donc à `doctrine:fixtures:load`.
  - En dev, une 404 s'affiche sous forme de page d'exception Symfony ; c'est normal.
- Panier (étape 8, 2026-12-02).
  - **Choix de l'utilisatrice :** panier ouvert à tout visiteur, compte exigé seulement à la commande ; page `/panier` et compteur dans l'en-tête.
  - **Stockage :** `CartService` en session, clé `panier`, `[uuid RFC 4122 => int]` ; quantités plafonnées au stock ; produits inactifs ou inconnus retirés à la lecture ; une requête (`findActiveByIds`).
  - **Pas de session démarrée en lecture**, donc pas de cookie pour un simple visiteur.
  - **Composants Live :** `AddToCartButtonComponent`, `CartLiveComponent`, `CartCounterComponent`, qui communiquent par l'événement `panier:modifie`. ux-live-component 3.8 n'a plus de jeton CSRF par action ; la protection repose sur les en-têtes `X-Requested-With` et `Accept`.
  - **Connexion :** panier conservé (stratégie `migrate`), perdu à la déconnexion (accepté).
  - **Contrôle du stock :** le stock réel sera revérifié à la commande (étape 9).
- Inscription concurrente : `RegistrationService` convertit la violation d'unicité en `App\Exception\EmailDejaUtiliseException` → erreur de formulaire 422 ; réinitialisation du mot de passe dans `wrapInTransaction` (le jeton reste valide si l'enregistrement échoue) (2026-12-02).

- Commande et workflow, choix de l'utilisatrice, 2026-12-02 (ADR 0006 acceptée) : **pas de réservation de stock**, décrément atomique au `pay` (étape 10) ; **email non confirmé bloquant** pour commander ; expiration des `pending_payment` reportée à « Plus tard » ; **commandes de démo** par le workflow dès l'étape 9 (client1 : `pending_payment`, `paid`, `shipped`, `cancelled` ; client2 : aucune) ; `refund` depuis `paid` et `shipped`, pas d'annulation par la cliente à l'étape 9 ; Vich `delete_on_update`/`delete_on_remove` à `false` (images des commandes passées conservées) ; référence affichée = UUID complet. Partie technique : transitions `checkout`, `pay`, `cancel`, `ship`, `refund` (constantes `App\Workflow\OrderTransition`), aucune garde de sécurité dans le workflow ; `CheckoutService` avec empreinte SHA-256 du panier (prix vus = prix commandés), contrôles avant `wrapInTransaction()` (qui ferme l'EntityManager en cas d'exception), panier vidé après validation de la transaction ; pas de verrou ni de colonne `version` sur `product` ; stock protégé au `pay` par `UPDATE ... WHERE stock >= :q` ; transitions de l'étape 10 sous verrou pessimiste de la ligne `customer_order` ; `OrderVoter` propriétaire seulement, refus en 404.

- Paiement factice (étape 10, 2026-12-03 ; choix de l'utilisatrice : produit retiré non payable, email conservé dans la transaction, reconnexion exigée, routes conditionnées dès maintenant) : `PaymentGatewayInterface::startPayment()` (alias `FakePaymentGateway`) ; `FakePaymentController` (`/paiement/{id}` en `ORDER_PAY`, POST `succes`/`echec`/`abandon` en `ORDER_VIEW` + CSRF par action et par commande) ; routes actives seulement si `PAYMENT_GATEWAY=fake` (`.env`), via le service de condition `App\Routing\PasserelleSimulee` (`env()` interdit dans les conditions de route) ; `OrderTransitioner` (transaction + verrou pessimiste, seul point de changement d'état après la création) ; `OrderPaidSubscriber` : décrément `UPDATE ... WHERE active = 1 AND stock >= :q`, sinon rollback et `cancel` ; `OrderContext::SANS_EFFETS` pour les fabriques ; `access_control` `IS_AUTHENTICATED_FULLY` sur `^/commande` et `^/paiement` (pages GET comprises) et `/connexion` accessible à une personne reconnue par cookie.

## Points ouverts

- `curl` lancé depuis le shell WSL renvoie `000` sur les ports publiés (8000/8080/8025), alors que tout répond depuis Windows : anomalie d'environnement WSL/Docker à surveiller.
- Expiration des commandes `pending_payment` abandonnées : « Plus tard » (commande console `app:commandes:expirer` appliquant la transition `cancel`, ADR 0006). Sans réservation de stock, elles ne bloquent rien.
- Taille des images produits (audit de l'étape 7, B5) : `Assert\Image` autorise 5M alors que PHP limite `upload_max_filesize` à 2M ; ajouter `maxWidth`/`maxHeight`/`maxPixels` et aligner nginx (`client_max_body_size` 8m). À traiter à l'étape 11 (back-office).
- Droits des fichiers (B6, constaté le 2026-12-02) : images Vich en `0666` et `public/media/cache` (Liip) en `0777` ; viser 0644/0755 avant la préproduction (étapes 12-13, `auditeur-securite` puis `devops`).
- Préproduction (audit de l'étape 7, reportés) : CSP complète et HSTS (M2) — autoriser le script en ligne du mode clair/sombre de `base.html.twig` (empreinte ou nonce) ; `trusted_proxies` et stockage des limiteurs partagé, Redis par ex. (M3) ; `APP_SECRET` via le coffre de secrets Symfony (M4) ; envoi asynchrone et temps constant pour le mot de passe oublié (B2) ; jetons dans les journaux (B3) ; `NotCompromisedPassword(skipOnError: true)` désactivé en test (appel externe) ; `IS_AUTHENTICATED_FULLY` pour les actions sensibles (fait pour `/commande` et `/paiement` à l'étape 10 ; à étendre à `/compte` si besoin).
- Énumération des comptes à l'inscription (B1) : le formulaire indique qu'un email est déjà utilisé. **Décision de l'utilisatrice attendue** (accepter, ou message neutre + email au titulaire).
- Back-office (étape 11) : mettre `#[IsGranted('ROLE_ADMIN')]` sur le futur `DashboardController`, en plus de l'`access_control`.
- Paiement, reportés (audit de l'étape 10, 2026-12-03) :
  - email de confirmation envoyé dans la transaction du `pay` (risque accepté par l'utilisatrice) : passer à un envoi asynchrone Messenger en préproduction ;
  - B4, avant Stripe : valider l'hôte de l'URL renvoyée par `startPayment()` (liste blanche) ;
  - B5, à l'étape 11 : une édition du stock par l'ORM (EasyAdmin) écrase un décrément concurrent du paiement → `#[ORM\Version]` sur `Product` ou ajustement atomique `stock = stock + :delta`.
- Foundry : option `enable_auto_refresh_with_lazy_objects` non définie (avertissement possible) ; à trancher.
