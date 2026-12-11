# 0010 — Internationalisation : anglais et japonais

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-08
- **Statut :** acceptée (2026-12-08, toutes les recommandations du § 9 retenues) ; amendée le 2026-12-08 après le lot 1 et le 2026-12-10 après les lots 2 à 5 (voir « Amendements »)
- **Auteur :** agent `architecte`
- **Liens :** ADR 0003 (snapshot `OrderItem`), 0004 (catégories), 0006 (commande, empreinte du panier), 0007 (back-office), 0008 (CSP), 0009 (préproduction, emails asynchrones, limites de la démo) ; `PLAN.md` étape 14 ; `.claude/MEMORY.md` (langues : anglais et japonais, source `README.md`)

## Contexte

L'étape 14 traduit « Maison Clavier » en **anglais** et en **japonais**. Le **français reste la langue source et la langue par défaut**. Les deux langues cibles sont déjà décidées (MEMORY, 2026-11-30) ; le reste est à concevoir.

État constaté dans le dépôt le 2026-12-08 (branche `feature/13/preproduction`) :

- **Configuration** : `symfony/translation` et `symfony/intl` installés, extension `intl` présente (ICU 76.1). `translation.yaml` : `default_locale: fr`, aucun `enabled_locales`, aucune `fallbacks`. `translations/` est vide. Aucun appel à `trans` dans le code, sauf `templates/security/connexion.html.twig` (erreur de connexion, domaine `security`) et la surcharge EasyAdmin `flash_messages.html.twig`. Pas de `twig/intl-extra`.
- **Routes** : 28 routes déclarées par attributs dans `src/Controller/`, toutes en chemins français sans préfixe (`/`, `/piano/{id}`, `/panier`, `/commande`, `/paiement/{id}`, `/compte`, `/connexion`, `/inscription`, `/mot-de-passe-oublie`, `/mentions-legales`, `/donnees-personnelles`…). Le back-office est servi par le chargeur `easyadmin.routes` (`/admin`). `/csp-rapport` est une route fixe : nelmio l'écrit dans `report-uri` et nginx de préproduction lui consacre un bloc `location = /csp-rapport`. Les composants Live passent par `/_components` (`config/routes/ux_live_component.yaml`, la ligne `/{_locale}/_components` y est déjà prévue en commentaire).
- **Code qui dépend des chemins ou des noms de route** :
  - `security.yaml` : `access_control` par expressions régulières `^/admin`, `^/compte`, `^/commande`, `^/paiement` ;
  - `LimitesDeDemoSubscriber` choisit le limiteur par `attributes->get('_route')` (`app_commande_valider`, `app_paiement_*`) ;
  - `form_login` (`check_path`, `default_target_path`) et `logout` par noms de route ;
  - 29 fichiers de tests fonctionnels appellent des chemins en dur (`/compte`, `/commande`, `/paiement/…`, `/admin`…) et 35 vérifient des textes français.
- **Textes en dur** (estimation par recherche dans le code) :
  - gabarits publics : environ 190 segments de texte et attributs (`aria-label`, `title`, `alt`) dans `base.html.twig`, `catalogue/`, `panier/`, `commande/`, `paiement/`, `account/`, `security/`, `registration/`, `reset_password/`, `components/`, `bundles/TwigBundle/Exception/` (404, 429) ;
  - emails : 4 messages (vérification, adresse déjà utilisée, réinitialisation, confirmation de commande), chacun en HTML et texte, environ 25 segments, plus les sujets dans `src/` ;
  - pages légales : `legal/mentions_legales.html.twig` (59 lignes) et `legal/donnees_personnelles.html.twig` (154 lignes), texte juridique rédigé en prose (droit belge, RGPD) ;
  - `src/` : 30 `addFlash` (dont `$e->getMessage()` d'exceptions « affichables telles quelles » : `CommandeException`, `PanierException`), 8 messages d'exception, 8 messages de contraintes (`Assert`, `UniqueEntity`) plus `MotDePasseRobuste`, une dizaine de libellés de formulaires publics, `OrderStatus::label()` (6 libellés, partagés avec le back-office), le message du 429 de `LimitesDeDemoSubscriber`, les messages du `AddToCartButtonComponent` ;
  - back-office : environ 60 libellés dans `src/Controller/Admin/`, plus `ResultatAdministrationCompte::message()` et `templates/admin/` ;
  - JavaScript : 8 libellés dans `son_controller.js`, `theme_controller.js`, `clavier_controller.js` (dont les noms de notes du clavier, en solfège français) ; `theme-init.js` et `piano.js` n'ont aucun texte visible.
- **Formats** : `<html lang="fr">` en dur ; filtre `prix` (`PriceExtension`) en arithmétique entière, format français « 16 500,00 € » ; dates par `|date('d/m/Y')` et `|date('d/m/Y à H:i')` (5 occurrences) ; « exemplaire(s) » construit par concaténation (pluriel).
- **Contenu en base** : `Product.name` (255), `Product.description` (TEXT), `Category.name` (unique), en français ; descriptions de démo produites par `PianoDeDemo::description()` (« Crapaud de 148 cm, finition noir laqué brillant… ») ; `VoixDePiano` lit la longueur du piano dans la description française (`NNN cm`). `OrderItem` copie `productName` au moment de l'achat (ADR 0003). Les images de démo ne contiennent aucun texte.
- **Emails** : `EnvoyeurEmail` **rend le corps avant l'envoi** (ADR 0009 § 6) ; le message Messenger ne contient donc que des textes déjà rendus. Tous les emails actuels partent pendant une requête de la personne concernée (inscription, renvoi, mot de passe oublié, paiement simulé). `TemplatedEmail::locale()` existe en 7.4 et `BodyRenderer` l'applique par `LocaleSwitcher`.
- **Session** : un simple visiteur ne démarre aucune session (panier en lecture compris, MEMORY « Panier ») ; des tests le vérifient.
- **Polices** : piles système Palatino (titres, prix) et linéale (texte), sans glyphes japonais ; aucune police distante (`font-src 'self'`, ADR 0008).
- **Cache HTTP** : aucun cache de page ; nginx ne met en cache que les fichiers statiques. `noindex` (en-tête et `<meta>`) actif partout tant que `DEMO_BANDEAU=1`.

## Décision

### 1. Sélection de la langue

**Options**

| Option | Pour | Contre |
|--------|------|--------|
| A. Préfixe d'URL, français **sans** préfixe (`/`, `/en/`, `/ja/`) | Une URL = une langue (partage de liens, `hreflang`, tests) ; adresses actuelles et tests existants inchangés ; aucun état côté serveur | `access_control` et code qui lit `_route` à adapter |
| B. Préfixe pour toutes les langues (`/fr/`, `/en/`, `/ja/`) | Symétrique | Casse toutes les URL actuelles (démo, emails déjà envoyés, 29 fichiers de tests) ; redirection de `/` obligatoire |
| C. Sous-domaine (`en.…`, `ja.…`) | Séparation nette | Pas encore de domaine ; certificats, `trusted_hosts`, nginx et cookies à multiplier ; impossible en dev sur `localhost:8000` sans artifice |
| D. Session ou cookie seulement (même URL) | Aucun changement de route | Démarre une session pour tout visiteur (contraire à l'existant) ou dépend d'un cookie ; une URL partagée change de langue selon la personne ; `hreflang` impossible |

**Recommandation : A.**

- **Routes localisées par préfixe** dans `config/routes.yaml` : l'import des contrôleurs reçoit `prefix: { fr: '', en: '/en', ja: '/ja' }`. Symfony crée `app_catalogue.fr`, `.en`, `.ja` (avec `_locale` par défaut) ; `path('app_catalogue')` produit automatiquement l'URL de la langue de la requête. À la correspondance, le matcher pose dans `_route` le **nom canonique** (`app_catalogue`, sans suffixe) et retire `_canonical_route` des attributs (amendement 1). Aucun gabarit n'a besoin de passer `_locale`.
- **Exclusions** : `src/Controller/Admin/` (servi par `easyadmin.routes`) et `RapportCspController` (adresse fixe de la CSP et de nginx) sont exclus de l'import localisé (`exclude:`) ; `RapportCspController` est importé à part, sans préfixe.
- **Composants Live** : `ux_live_component.yaml` importé avec le même préfixe localisé (`/_components`, `/en/_components`, `/ja/_components`). L'URL du composant est générée au premier rendu dans la langue de la page, donc les actions Live (ajout au panier, compteur) répondent dans la bonne langue. **À vérifier au lot 1** par un test fonctionnel (une action Live sous `/en/` renvoie du texte anglais).
- **Chemins** : les segments restent **en français** sous le préfixe (`/en/panier`, `/ja/compte`). Traduire les segments (`/en/cart`) est possible par chemins localisés (`#[Route(path: ['fr' => '/panier', 'en' => '/cart', 'ja' => '/cart'])]`) mais multiplie les expressions de `access_control` et les cas de test ; sans intérêt tant que le site est en `noindex`. Question 2 (§ 9).
- **`framework.enabled_locales: [fr, en, ja]`**, `default_locale: fr`, `translator.fallbacks: [fr]`, `set_content_language_from_locale: true` (en-tête `Content-Language`). Une `BackedEnum` `App\Enum\Langue` (`fr`, `en`, `ja`) sert de source unique en PHP (colonne `Order.locale`, sélecteur, tests) ; un test d'architecture vérifie qu'elle correspond à `enabled_locales`.
- **`<html lang="{{ app.request.locale }}">`** dans `base.html.twig` (et `lang` correct dans les emails : `<html lang="…">`).

**Détection initiale** (Accept-Language) — options : (a) aucune, le sélecteur suffit ; (b) redirection 302 de la **seule page d'accueil `/`** vers `/en/` ou `/ja/` quand `Accept-Language` préfère l'une de ces langues et qu'aucun cookie de langue n'existe ; (c) redirection sur toutes les pages (écartée : une URL française partagée deviendrait inaccessible, et les robots et tests sans en-tête se comportent autrement). **Recommandation : (b)**, dans un écouteur `kernel.request` limité à la route `app_catalogue` avec la locale `fr` (soit `_route` canonique et `_locale` = `fr` : amendement 1) en GET sans paramètre `page`, avec `Vary: Accept-Language, Cookie` sur la réponse de `/`. Question 3. Précisé par l'amendement 8 : GET ou HEAD, requête principale, **aucune** chaîne de requête, et un cookie `langue` valide décide de la langue.

**Mémorisation** — pas de session (un visiteur n'en a pas, et la langue est déjà dans l'URL). Un **cookie `langue`** (valeur `fr|en|ja`, `SameSite=Lax`, `Secure` en HTTPS, `Path=/`, 1 an, non `HttpOnly` car posé par le navigateur) est écrit par un petit contrôleur Stimulus au clic sur le sélecteur ; ~~il ne sert **qu'à** empêcher la redirection de l'accueil de contredire un choix explicite (`langue=fr` sur `/` : pas de redirection)~~ — remplacé par l'amendement 8 : un cookie valide **décide** de la langue de l'accueil. Cookie fonctionnel exempté de consentement, mais à mentionner dans la page « Données personnelles ». (La question 3 ayant été tranchée en (b), le cookie est retenu.)

**Sélecteur dans l'en-tête** : trois liens `FR · EN · 日本語` (chaque libellé dans sa propre langue, avec `lang` et `hreflang`), `aria-current="true"` sur la langue courante. La cible est la même page dans l'autre langue, générée à partir de `_route` (nom canonique), de `_route_params` (clés en `_` écartées) et d'une **liste blanche** de paramètres de requête, avec `_locale` remplacé ; l'extension Twig `App\Twig\LangueExtension` produit cette liste (amendement 2). Sur les pages sans `_route` (erreurs, back-office) ou si la génération échoue, lien vers l'accueil de chaque langue. Aucun JavaScript requis pour naviguer (le Stimulus ne fait que poser le cookie), compatible CSP.

**`hreflang`** : `<link rel="alternate" hreflang="fr|en|ja|x-default" href="…">` absolus (via `url()`), `x-default` = français, sur les pages GET publiques (absents des pages privées : amendement 3). Le site est en `noindex` tant que la démo est active : utilité réelle nulle aujourd'hui, coût faible, et prêt pour la production.

**Sécurité et code dépendant des chemins** (obligatoire, sinon contournement) :

- `access_control` : `^/(?:(?:en|ja)/)?compte`, `^/(?:(?:en|ja)/)?commande`, `^/(?:(?:en|ja)/)?paiement` ; `^/admin` inchangé. Un test vérifie chaque règle sous chaque préfixe.
- **`LimitesDeDemoSubscriber`** : ~~sous une route localisée, `_route` vaut `app_commande_valider.en`~~ — hypothèse fausse (amendement 1) : `_route` vaut déjà le nom canonique `app_commande_valider` sous `/en/` et `/ja/`, le `match` actuel fonctionne tel quel (vérifié par test). Aucun changement de code, pas de test d'architecture interdisant `_route`.
- `form_login`, `logout`, point d'entrée : `HttpUtils` compare aussi par génération d'URL (`generatesRequestPath`) et propage `_locale` à `default_target_path` ; rien à changer, mais tests de connexion et de déconnexion sous `/en/`.
- Pages d'erreur (404, 429) : la locale vient de la route trouvée ; pour une 404 sans route, un écouteur d'exception déduit la langue du premier segment (`/en/…`, `/ja/…`), sinon français.

### 2. Contenu en base (pianos, catégories)

**Options**

| Option | Pour | Contre |
|--------|------|--------|
| A. Non traduit (noms et descriptions en français partout) | Rien à faire | Page japonaise à moitié en français ; descriptions illisibles pour la cible |
| B. **Colonnes par langue** (`name_en`, `name_ja`, `description_en`, `description_ja`, `category.name_en`, `name_ja`), nullables, repli sur le français | Champs natifs d'EasyAdmin, une seule requête, migration simple, fixtures triviales | Une migration par langue ajoutée ; schéma « large » |
| C. Entité de traduction (`ProductTranslation` : produit, langue, nom, description, unique (produit, langue)) | Normalisée, langues ajoutées sans migration | Jointures ou N+1 sur le catalogue paginé, `CollectionField` EasyAdmin pénible à saisir, cascade et orphelins à gérer |
| D. Colonne JSON (`name_translations`) | Souple | Pas de validation par champ, formulaire EasyAdmin à écrire, tri et contraintes impossibles en SQL |
| E. Bundle tiers (`gedmo/doctrine-extensions` Translatable, `knplabs/doctrine-behaviors`) | Tout fait | Dépendance lourde, compatibilité Doctrine 3 / PHP 8.5 / objets paresseux natifs à éprouver (ADR 0005), écouteurs magiques contraires à l'encapsulation |

**Recommandation : B.** Trois langues fixées par le produit, douze pianos et une catégorie : la simplicité l'emporte.

- `Product` : `nameEn`, `nameJa` (`VARCHAR(255)` nullables), `descriptionEn`, `descriptionJa` (`TEXT` nullables) ; `Category` : `nameEn`, `nameJa` (nullables, **pas** d'unicité : seule `name` française reste unique). Accesseurs `getNom(Langue $langue): string` et `getDescriptionTraduite(Langue $langue): ?string` avec repli sur le français si vide ; filtres Twig `nom_traduit`, `description_traduite` (lecture de `app.request.locale`).
- Le français reste **obligatoire** (contraintes actuelles inchangées) ; anglais et japonais **facultatifs** : sans traduction, le texte français s'affiche (avec `lang="fr"` sur l'élément, pour la synthèse vocale et la police).
- **Tri du catalogue** : inchangé, par `name` français (noms de marque et de modèle presque identiques dans les trois langues ; pagination déterministe ; le tri SQL d'un texte japonais par collation `utf8mb4` serait approximatif).
- **`VoixDePiano`** continue de lire la description **française** : aucun changement.
- **Migration** unique (agent `migrations`) : 6 colonnes nullables, plus `customer_order.locale` (§ 5). Aucune donnée existante à transformer ; compatible avec un déploiement par bascule (ADR 0009 § 4 : colonnes ajoutées, nullables ou avec défaut).
- **EasyAdmin** : onglet « Traductions » dans `ProductCrudController` et `CategoryCrudController` (`TextField`, `TextareaField`), colonne d'index « Traductions manquantes » listant les langues **sans** traduction (amendement 9). Le back-office reste en français (§ 5).
- **Démo** : `CatalogueDeDemo` et `PianoDeDemo` fournissent nom, type, finition et description dans les trois langues (`PianoDeDemo::description(Langue)`), utilisés par `AppStory` **et** `app:demo:installer` (production). Les identifiants déterministes (clé = nom français) ne changent pas.
- **Snapshot `OrderItem`** (ADR 0003) : `productName` est copié **dans la langue de la commande** (`Order.locale`), c'est-à-dire ce que la cliente a vu et accepté. Le snapshot reste immuable et sans setter ; le back-office affiche la langue de la commande à côté des lignes. Alternative écartée : copier le nom français et le nom traduit (deux colonnes de snapshot) — redondant tant que les noms sont des noms de marque. `productImage` et `unitPriceInCents` ne changent pas.
- **Empreinte du panier** (ADR 0006) : elle porte sur `uuid:quantité:prix`, pas sur les noms ; changer de langue entre le récapitulatif et la validation ne la casse pas. Invariant à garder (test).

### 3. Fichiers de traduction

- **Format : YAML** avec ICU (`translations/messages+intl-icu.fr.yaml`, `.en.yaml`, `.ja.yaml`), parce que l'utilisatrice relit les fichiers : YAML se lit et se compare (`git diff`) bien mieux que XLIFF. XLIFF (format recommandé par Symfony, notes et états pour traducteurs professionnels) est écarté faute de traducteurs externes ; `translation:extract --format=yaml` reste utilisable.
- **Domaines** : `messages` (site public, flashes, exceptions affichables, JS), `validators` (messages des contraintes, domaine lu automatiquement par le validateur), `emails` (sujets et corps), `admin` non créé (§ 5). Les domaines fournis par Symfony (`security`, `validators` des contraintes standard) existent déjà en `en` et `ja`.
- **Clés sémantiques** hiérarchiques (`catalogue.titre`, `panier.vide`, `paiement.flash.refuse`, `commande.statut.paid`), y compris pour le français. Clés = texte source écartées : toute retouche du texte français casserait les liens avec `en` et `ja` et les tests qui cherchent la clé. Les clés sont en français sans accents (cohérent avec le code).
- **Messages paramétrés** : syntaxe ICU (`{quota, plural, one {# exemplaire} other {# exemplaires}}` ; en japonais, `other` seul).
- **Code PHP** :
  - flashes traduits au moment de `addFlash` (`TranslatorInterface::trans()`, langue de la requête ; la page suivante est dans la même langue) ;
  - exceptions « affichables » (`CommandeException`, `PanierException`, `QuotaDemoDepasseException`…) : elles portent un `TranslatableMessage` (clé + paramètres) au lieu d'une phrase ; le contrôleur ou le composant Live le traduit. `getMessage()` garde une phrase technique pour les journaux ;
  - `OrderStatus` implémente `Symfony\Contracts\Translation\TranslatableInterface` (clés `commande.statut.*`) ; `label()` disparaît au profit de `|trans` (en Twig) ou `trans()` (PHP) — en place tel quel (amendement 7) ;
  - contraintes : `message: 'inscription.email.obligatoire'` (domaine `validators`) ;
  - libellés de formulaires publics : clés, `translation_domain` par défaut.
- **Contrôle des traductions manquantes** :
  - `lint:translations` (syntaxe ICU et YAML) et `debug:translation en --only-missing` / `ja` (code de sortie 65 si une clé manque) ajoutés à `verificateur` et à la CI — en CI, `--only-missing` limité aux domaines `messages` et `emails` (amendement 13) ;
  - **test d'architecture** `TraductionsCompletesTest` : les trois fichiers de chaque domaine ont exactement le même jeu de clés et les mêmes paramètres ICU ;
  - **test d'architecture** `AucunTexteEnDurTest` : le lexer Twig parcourt les gabarits publics (hors `admin/`, `bundles/EasyAdminBundle/`, `legal/*.{fr,en,ja}.html.twig`) et refuse tout jeton `TEXT` contenant des lettres une fois les balises retirées, ainsi que les attributs `title`, `alt`, `aria-label`, `placeholder` littéraux ; liste blanche explicite (nom de marque « Maison Clavier », libellés du sélecteur de langue) ;
  - en `test`, `translator.logging` activé n'est pas suffisant (pas d'échec) : ce sont les deux tests ci-dessus qui font foi.

### 4. Formats

- **Prix** : toujours en **euros** (aucune conversion de devise, pas de taux à maintenir). Le filtre `prix` reste en **arithmétique entière** (CLAUDE.md : aucun `float`, même à l'affichage) et reçoit une table par langue : séparateur décimal, séparateur de milliers, position du symbole.
  - fr : `16 500,00 €` (espace fine insécable U+202F, espace insécable avant `€`, comme aujourd'hui) ;
  - en : `€16,500.00` ;
  - ja : `€16,500.00` (forme CLDR de l'euro en japonais).
  - Écartés : `NumberFormatter::formatCurrency()` et `format_currency` de `twig/intl-extra`, qui prennent un `float` ; `MoneyField`/`MoneyType` (déjà écartés, ADR 0007). Les sorties attendues sont écrites en dur dans les tests unitaires (aucun oracle en `float`).
- **Dates** : `twig/intl-extra` (`format_date`, `format_datetime`, sans `format_currency`), fuseau `Europe/Brussels` explicite. Format `medium` pour les dates de commande (« 8 déc. 2026 », « Dec 8, 2026 », « 2026/12/08 ») et `medium`/`short` pour les expirations de liens dans les emails. Remplace les 5 `|date('d/m/Y…')`.
- **Pluriels et variables** : ICU MessageFormat (§ 3) ; plus aucune concaténation de phrase dans `src/`.
- **Japonais, typographie** (`assets/styles/app.css`) :
  - `:lang(ja)` redéfinit `--serif` (pile Palatino actuelle, puis `"Hiragino Mincho ProN", "Yu Mincho", YuMincho, "Noto Serif JP", "Noto Serif CJK JP", serif`) et `--sans` (pile linéale actuelle sans `system-ui`, puis `"Hiragino Sans", "Hiragino Kaku Gothic ProN", "Yu Gothic UI", "Yu Gothic", Meiryo, "Noto Sans JP", "Noto Sans CJK JP", sans-serif`) ; les noms Palatino restent en tête de la pile, de sorte que les chiffres et lettres latins (prix, noms de marque) gardent la police actuelle et que seuls les caractères japonais passent à la police japonaise ;
  - pas d'espacement de lettres (`letter-spacing: 0`) ni d'italique synthétique en japonais ; `line-break: strict` et `word-break: auto-phrase` (amélioration progressive) ;
  - **aucune police distante ni auto-hébergée** : une police japonaise pèse plusieurs Mo par graisse ; la CSP (`font-src 'self'`) le permettrait, mais le poids et la licence ne valent pas le gain pour une démo.
- **Nom du site** : « Maison Clavier » reste tel quel dans toutes les langues (nom de marque) ; seul le sous-titre est traduit.

### 5. Emails, back-office, pages légales, JavaScript

**Emails**

- La **langue voyage avec la commande, pas avec le message Messenger** : `EnvoyeurEmail` rend le corps avant la mise en file (ADR 0009 § 6), le message ne contient que des textes rendus. Il suffit que le rendu ait lieu dans la bonne langue.
- Emails de compte (vérification, renvoi, adresse déjà utilisée, réinitialisation) : langue de la **requête** en cours (la personne qui agit) ; sujets par `trans()`.
- Emails de commande : nouvelle colonne **`customer_order.locale`** (`VARCHAR(2)` `enumType: Langue`, `NOT NULL DEFAULT 'fr'`), posée par `CheckoutService` à la création à partir de la langue de la requête, sans setter. `OrderConfirmationMailer` enveloppe sujet, URL et rendu dans `LocaleSwitcher::runWithLocale($order->getLocale()->value, …)` (et `TemplatedEmail::locale()`) : l'URL `app_compte_commande` sort avec le bon préfixe. Indispensable pour la future passerelle Stripe, dont le webhook n'a pas la langue de la cliente, et pour les futurs emails d'expédition et de remboursement déclenchés depuis le back-office.
- **`User.locale` écarté pour l'instant** : aucun email actuel n'est envoyé hors d'une requête de la cliente ou hors du contexte d'une commande. À reconsidérer avec les emails d'expédition (« Plus tard »).

**Back-office** : **reste en français** (une seule administratrice francophone ; ~60 libellés EasyAdmin pour aucun utilisateur). `/admin` n'a pas de préfixe, la requête est donc en `fr` et EasyAdmin utilise ses propres traductions françaises. Seuls changements : onglets « Traductions » (§ 2), colonne « Langue » des commandes, et `OrderStatus` affiché par `|trans` (rendu en français). `ResultatAdministrationCompte::message()` et les flashes d'administration restent en français, en dur (exclus du test `AucunTexteEnDurTest`).

**Pages légales** : un gabarit **par langue** (`legal/mentions_legales.fr.html.twig`, `.en.`, `.ja.` ; idem pour `donnees_personnelles`), choisi par `LegalController` selon la langue, plutôt que des dizaines de clés pour de la prose juridique. Les versions anglaise et japonaise commencent par un avertissement : « Traduction fournie à titre informatif ; seule la version française fait foi », avec un lien vers la version française. Les variables (`editrice_nom`, `editrice_email`, `hebergeur_*`) restent communes. La page « Données personnelles » ajoute le cookie `langue` (§ 1) dans les trois langues. Un test vérifie que les trois versions existent et contiennent les mêmes variables. Question 5.

**JavaScript** : les libellés passent par les **valeurs Stimulus** posées dans le gabarit (`data-son-libelle-activer-value="{{ 'son.activer'|trans }}"`, etc.), échappées par Twig et compatibles CSP (aucun script en ligne, aucune requête). Écartés : `symfony/ux-translator` (exporte un catalogue entier en module JS, chaîne de génération en plus, pour 8 chaînes) et `willdurand/js-translation-bundle` (dépendance tierce, script généré). Noms de notes du clavier (`Do`, `Ré`…) : solfège en français, lettres `C D E F G A B` en anglais, `ドレミ` en japonais (transmis aussi par valeur Stimulus) — confirmé par l'utilisatrice le 2026-12-09 (amendement 10). Les touches du clavier d'ordinateur (`KeyboardEvent.code`) ne changent pas.

### 6. Qui traduit, et découpage en lots

**Traductions** : Claude rédige l'anglais et le japonais (registre soutenu et poli : 丁寧語 / です・ます en japonais) ; l'utilisatrice relit l'anglais ; le japonais ne peut pas être relu par un locuteur natif dans ce projet. Retenu (question 6) : le dire dans le `README.md` et dans la page « Mentions légales » japonaise (« traduction non relue par un locuteur natif ») — étendu au pied de page de toutes les pages `/ja/` et à la page « Données personnelles » japonaise (amendement 11).

**Lots** (chacun : `dev-symfony` → `testeur` → `verificateur`, la suite existante servant de filet : le français ne doit pas changer d'un caractère) :

1. **Socle de langue** — `enabled_locales`, `Langue`, routes localisées (exclusions admin et CSP), route Live localisée, `access_control`, `LimitesDeDemoSubscriber` vérifié sous chaque préfixe (inchangé, `_route` étant canonique), `<html lang>`, `Content-Language`, sélecteur, `hreflang`, locale des pages d'erreur. Textes encore français partout. Tests : toutes les routes GET publiques répondent 200 sous `/`, `/en/`, `/ja/` ; `access_control` et limiteurs sous chaque préfixe (garde-fou `RegleLangueTest`, amendement 4) ; connexion et déconnexion sous `/en/` ; action Live sous `/en/` ; aucune session pour un visiteur ; `/csp-rapport` et `/admin` inchangés. **`auditeur-securite`** à la fin de ce lot (routes, contrôle d'accès, limiteurs).
2. **Extraction du français** — clés dans `messages`, `validators`, `emails` (fichiers `fr` seuls), gabarits publics, composants, flashes, exceptions en `TranslatableMessage`, `OrderStatus` traduisible, contraintes, formulaires, valeurs Stimulus. Tests : suite existante intacte ; `AucunTexteEnDurTest`.
3. **Anglais et japonais** — fichiers `en` et `ja`, typographie japonaise, filtre `prix` et dates par langue (`twig/intl-extra`), noms de notes. Tests : `TraductionsCompletesTest`, `lint:translations`, `debug:translation --only-missing` (aussi en CI, agent `devops`), tests unitaires de `prix` et des dates, quelques tests fonctionnels de pages en `en` et `ja`.
4. **Contenu et commandes** — migration (agent `migrations`), colonnes traduites, `Order.locale`, snapshot dans la langue de la commande, EasyAdmin (onglets, colonnes), catalogue de démo traduit (`AppStory` et `app:demo:installer`), emails de commande par `LocaleSwitcher`. Tests : repli sur le français, snapshot en japonais, email de confirmation en japonais avec lien `/ja/compte/commandes/…`, empreinte du panier stable après changement de langue, `refresh()` des entités (ADR 0005).
5. **Pages légales et détection** — gabarits légaux par langue, cookie `langue`, redirection de `/` (question 3 tranchée en (b)), documentation (`overview.md`, `database-schema.md`, `README.md` : agent `redacteur-docs`). Tests : redirection selon `Accept-Language` et cookie, `Vary`, trois versions des pages légales (voir aussi l'amendement 12 sur l'en-tête `Accept-Language` des tests).

### 7. Schéma, workflow, événements

- **Schéma** : une migration (lot 4) — `product.name_en`, `name_ja`, `description_en`, `description_ja`, `category.name_en`, `name_ja` (nullables), `customer_order.locale` (`VARCHAR(2) NOT NULL DEFAULT 'fr'`). Les commandes existantes prennent `fr`, ce qui est exact.
- **Workflow `order_process`** : aucune place, transition ni garde modifiée. `OrderPaidSubscriber` (sur `workflow.order_process.completed.pay`) envoie toujours l'email ; il obtient la langue par `Order::getLocale()`.
- **Événements** : nouvel écouteur `kernel.request` pour la redirection de l'accueil (lot 5) et adaptation de l'écouteur d'exception pour la locale des 404.

### 8. Invariants préservés

- Montants en **centimes entiers** : le filtre `prix` reste entier, aucun `float` introduit (pas de `NumberFormatter` monétaire).
- **UUIDv7** : inchangés ; identifiants de démo toujours dérivés du nom français.
- **Snapshot `OrderItem`** immuable, sans setter, `readonly` sur les scalaires (ADR 0003, 0005) ; seul le contenu copié dépend de la langue de la commande.
- **Transitions par le workflow uniquement** ; `Order.locale` est posé à la construction, sans setter, comme `status` n'a pas de `setStatus()`.
- **`PaymentGatewayInterface`** inchangée ; les routes de paiement restent conditionnées par `PasserelleSimulee`.
- **CSP** (ADR 0008) inchangée : aucun script ni style en ligne ajouté, aucune ressource distante.
- **Pas de session** pour un simple visiteur.
- **Limites de la démo** (ADR 0009 § 8) actives dans les trois langues.

## Conséquences

- Les URL françaises actuelles, les liens déjà envoyés par email et les 613 tests restent valables ; les versions anglaise et japonaise s'ajoutent sous `/en/` et `/ja/`.
- Tout nouveau code qui compare un nom de route lit `_route`, qui porte le nom canonique (amendement 1) ; toute nouvelle règle d'`access_control` doit couvrir les préfixes (tests d'architecture et fonctionnels à l'appui).
- Tout nouveau texte visible passe par une clé, dans les trois langues (le test de complétude bloque sinon) : coût permanent pour chaque évolution.
- Ajouter une langue : une valeur de `Langue`, un préfixe, les regex d'`access_control` (amendement 4), des fichiers de traduction, **une migration** (colonnes), des gabarits légaux.
- Les données saisies en back-office demandent une traduction manuelle ; à défaut, le français s'affiche.
- Ampleur estimée : environ **300 clés** par langue (≈ 190 dans les gabarits publics, ≈ 25 pour les emails, ≈ 70 dans `src/`, 8 en JavaScript, 6 statuts), soit ≈ 900 entrées au total, plus 4 gabarits légaux traduits (≈ 210 lignes de prose chacun pour la paire) ; environ **85 à 95 fichiers** touchés (≈ 40 gabarits, ≈ 25 fichiers PHP de `src/`, 4 contrôleurs Stimulus, `app.css`, 4 fichiers de configuration, 1 migration, 9 fichiers de traduction, ≈ 15 fichiers de tests). La suite de tests gagne quelques dizaines de cas (à grouper par fournisseurs de données pour ne pas allonger la durée, déjà de 4 min 30).

## Alternatives écartées

- **Tout préfixer, y compris le français** (`/fr/`) : casse les URL et les tests existants pour un gain purement esthétique.
- **Sous-domaines** : dépend d'un domaine qui n'existe pas encore et multiplie la configuration TLS et nginx.
- **Langue en session ou en cookie seul** : démarre des sessions pour les visiteurs ou rend les URL ambiguës.
- **Entité de traduction, JSON ou bundle Translatable** pour le contenu : plus lourds que trois paires de colonnes pour trois langues figées (§ 2).
- **Clés = texte français** : fragiles à la moindre retouche du français.
- **XLIFF** : moins lisible pour la relecture par l'utilisatrice.
- **`format_currency` / `NumberFormatter` monétaire** : passent par un `float`.
- **Police japonaise auto-hébergée** : plusieurs Mo pour une démo.
- **Back-office traduit** : aucun utilisateur non francophone.
- **Traduction des pages légales par clés** : illisible et fragile pour de la prose juridique.
- **`symfony/ux-translator` ou bundle de traduction JS** : disproportionnés pour 8 chaînes.
- **`User.locale`** : inutile tant qu'aucun email n'est envoyé hors d'une requête ou d'une commande.

## Amendements (2026-12-08, lot 1)

Constats de l'implémentation du lot 1 (agents `dev-symfony` et `auditeur-securite`). Les phrases du § 1, du § 6 et des « Conséquences » qui reposaient sur `_canonical_route` sont corrigées ci-dessus et renvoient ici.

1. **`_route` porte le nom canonique.** En Symfony 7.4, pour une route localisée, le matcher remplace `_route` par le nom canonique (`app_commande_valider`, sans `.en`) et retire `_canonical_route` des attributs (`vendor/symfony/routing/Matcher/UrlMatcher.php:208-210`, `Matcher/Dumper/CompiledUrlMatcherDumper.php:446-448`). `_canonical_route` n'est donc **pas** disponible comme attribut de requête. Conséquences : `LimitesDeDemoSubscriber` fonctionne tel quel sous `/en/` et `/ja/` (testé) ; le sélecteur de langue et les `hreflang` utilisent `_route` + `_route_params` ; le test d'architecture interdisant `attributes->get('_route')` est **abandonné** (il n'a plus d'objet).
2. **Liens de langue (sélecteur et `hreflang`)** : seule une **liste blanche** de paramètres de la chaîne de requête est recopiée (aujourd'hui `page`, constante `PARAMETRES_DE_REQUETE_AUTORISES` de `src/Twig/LangueExtension.php`) ; les clés de `_route_params` commençant par `_` sont écartées (`_locale` est reposé explicitement) ; **repli vers l'accueil de la langue** si la génération lève une exception de routage ou renvoie `''` (cas de `strict_requirements: null` en prod). Remplace le `merge(app.request.query.all)` initial, qui recopiait n'importe quel paramètre dans des liens absolus (audit B1, B3).
3. **`hreflang` absents des pages privées** : compte, commande, paiement, vérification d'email, réinitialisation du mot de passe (routes et préfixes de route listés dans `LangueExtension`). Le sélecteur de langue y reste disponible.
4. **`access_control`** : regex explicites `^/(?:(?:en|ja)/)?compte`, `…commande`, `…paiement` ; `^/admin` inchangé. Garde-fou : `tests/Architecture/RegleLangueTest.php` parcourt le routeur et vérifie que chaque route compte/commande/paiement, dans chaque langue de `Langue::codes()`, est couverte par la bonne règle (audit B2). **Ajouter une langue impose de mettre à jour ces regex** ; le test échoue sinon.
5. **Locale des 404 sans route** : déduite du premier segment de chemin (`/en/…`, `/ja/…`, sinon français) par `App\EventSubscriber\LocaleDesErreursSubscriber`.
6. **Pour le lot 4 (info de l'audit)** : les emails envoyés hors requête (worker Messenger, future passerelle Stripe, back-office) n'auront pas la langue de la cliente dans le contexte du routeur ; ils doivent passer par `LocaleSwitcher::runWithLocale($order->getLocale()->value, …)` comme prévu au § 5, y compris pour la génération des URL.

## Amendements (2026-12-10, lots 2 à 5)

Constats de l'implémentation des lots 2 à 5 (lots 1 à 4 committés, dernier `78a90ec` ; lot 5 dans `67b8fb6` et l'arbre de travail) et décisions de l'utilisatrice des 2026-12-09 et 2026-12-10. La numérotation prolonge celle du lot 1 ; les phrases concernées des § 1 à 6 renvoient ici.

7. **`OrderStatus` traduisible : conforme au § 3.** `App\Enum\OrderStatus` **implémente bien** `Symfony\Contracts\Translation\TranslatableInterface` : sa méthode `trans(TranslatorInterface $translator, ?string $locale = null): string` est celle qu'impose l'interface (clé `commande.statut.<valeur>`, domaine `messages`) ; `label()` a disparu. Usages : `{{ order.status|trans }}` dans `account/commande.html.twig` et `account/_orders_table.html.twig` (le filtre `trans` de Twig accepte un `TranslatableInterface`), `{{ statut|trans }}` dans `admin/dashboard.html.twig`, `{{ field.value|trans }}` dans `admin/field/statut.html.twig`, et `OrderStatus::from($valeur)->trans($this->translator)` pour les libellés du filtre de statut d'`OrderCrudController`. Sous `/admin` (sans préfixe, locale `fr`), les libellés sortent en français : le back-office reste en français sans texte de statut en dur (§ 5).
8. **Cookie `langue` : il décide de la langue de l'accueil** (décision de l'utilisatrice, 2026-12-10 ; remplace la phrase « ne sert qu'à empêcher la redirection » du § 1). Sur `/` (route `app_catalogue`, locale `fr`), requête principale en GET ou HEAD :
   - **aucune chaîne de requête** (quelle qu'elle soit, pas seulement `page`) : sinon jamais de redirection ;
   - **cookie `langue` valide** (chaîne égale à `fr`, `en` ou `ja`, validée par `Langue::tryFrom`) : `en` ou `ja` → **302** vers `/en/` ou `/ja/` ; `fr` → pas de redirection. `Accept-Language` n'est alors pas lu ;
   - **sans cookie valide** (absent, inconnu, tableau) : comportement de l'option (b), selon `Accept-Language` ;
   - **pas d'exclusion des robots** (le site est en `noindex` ; un robot sans cookie ni `Accept-Language` reste sur le français) ;
   - **`Vary: Accept-Language, Cookie`** sur la réponse de `/`, redirection comprise ;
   - le cookie est posé **uniquement** par le contrôleur Stimulus `assets/controllers/langue_controller.js` au clic sur un lien du sélecteur (code vérifié contre `fr|en|ja`, `Path=/`, 1 an, `SameSite=Lax`, `Secure` en HTTPS) ; le serveur ne l'écrit jamais. Aucune boucle possible : `/en/` et `/ja/` ont une locale autre que `fr`.
   Conséquence : un choix explicite dans le sélecteur ramène l'accueil dans cette langue, même depuis un lien vers `/` partagé ; les autres pages françaises (lien direct) restent en français. La page « Données personnelles » décrit ce rôle dans les trois langues. Implémentation : `App\EventSubscriber\RedirectionAccueilSubscriber`.
9. **Back-office : colonne « Traductions manquantes ».** Dans `ProductCrudController` et `CategoryCrudController`, la colonne d'index (propriété calculée `languesSansTraduction`) affiche les langues **auxquelles il manque** une traduction (`Langue::libelle()` : « EN, 日本語 »), ou « — » si tout est traduit ; pour un piano, une langue est manquante si son nom manque, ou sa description quand la description française existe. Choix confirmé par l'utilisatrice le 2026-12-10 (plutôt que les langues présentes) : la colonne sert de liste de travail. Les commandes ont une colonne « Langue » en lecture seule (`admin/field/langue.html.twig`).
10. **Noms de notes du clavier par langue** (choix de l'utilisatrice, 2026-12-09) : Do, Do dièse, Ré… en français ; C, C sharp, D… en anglais (écrits en toutes lettres pour la synthèse vocale) ; ド, ド♯, レ… en japonais. Clé `clavier.notes` (liste de douze demi-tons) des catalogues `messages`, transmise à `clavier_controller.js` par la valeur Stimulus `notes` ; elle alimente les `title` des touches. Les touches du clavier d'ordinateur (`KeyboardEvent.code`) ne changent pas.
11. **Mention « japonais non relu »** : en **pied de page de toutes les pages `/ja/`** (`base.html.twig`, affichée seulement quand la locale est `ja`, clé `pied.japonais_non_relu`), présente dans les **trois** catalogues `messages` pour respecter la parité exigée par `TraductionsCompletesTest` ; et **en tête des deux pages légales japonaises** (`legal/mentions_legales.ja.html.twig`, `legal/donnees_personnelles.ja.html.twig`), dans l'avertissement « seule la version française fait foi ». Elle reste aussi dans le `README.md`.
12. **Tests fonctionnels et `Accept-Language`** : `Request::create()` (donc le client de test) envoie par défaut `HTTP_ACCEPT_LANGUAGE: en-us,en;q=0.5`. Depuis la redirection de l'accueil, une requête sur `/` sans en-tête explicite est redirigée vers `/en/`. **Tout test fonctionnel qui vise `/` passe `['HTTP_ACCEPT_LANGUAGE' => 'fr']`** (ou un cookie `langue=fr`) ; les tests de détection (`tests/Functional/Langue/DetectionDeLangueTest.php`) fixent l'en-tête explicitement dans chaque cas. Les autres chemins ne sont pas concernés.
13. **CI : `debug:translation --only-missing` limité aux domaines `messages` et `emails`** (décision du 2026-12-09), pour `en` et `ja` (`.github/workflows/ci.yml`). Les messages `validators` propres au back-office (`src/Dto/Admin/`, `src/Service/Admin/`, contraintes d'administration) restent en français **en dur**, si bien que l'extracteur les signalerait à tort comme manquants ; la parité des clés du domaine `validators` reste garantie par `TraductionsCompletesTest`. `lint:translations` et `lint:yaml translations/` couvrent tous les domaines. Les mêmes contrôles sont lancés par `verificateur` (`.claude/agents/verificateur.md` : `lint:yaml config/ translations/`, `lint:translations`, puis `debug:translation <langue> --only-missing` pour `en` et `ja`, domaines `messages` et `emails`, toute clé manquante étant un échec) : l'écart relevé avec le § 3, qui les annonçait aussi pour `verificateur`, est résolu.
14. **Risques acceptés (audit du lot 5)**, acceptés par l'utilisatrice le 2026-12-10 :
   - **Turbo (corrigé, pour mémoire)** : le préchargement au survol du lien « FR » (`/`) suivait la 302 due à un cookie `en`/`ja` encore présent, et Turbo affichait `/en/` après le clic, la réponse préchargée datant d'avant la pose du nouveau cookie. Les liens du sélecteur (`templates/_langues.html.twig`) portent **chacun** `data-turbo="false"` et `data-turbo-prefetch="false"` : dans la version de Turbo installée, l'attribut posé sur un ancêtre ne suffit pas à couper le préchargement. Garde-fou : `tests/Functional/Langue/DetectionDeLangueTest.php` vérifie les deux attributs sur chaque lien.
   - **B1, accepté** : le cookie n'est posé que par le clic JavaScript (amendement 8). Sans JavaScript, ou par un clic du milieu / « ouvrir dans un nouvel onglet » sur « FR », un cookie `en`/`ja` existant n'est pas remplacé et `/` redirige encore vers `/en/` ou `/ja/`. On en sort par un clic normal sur le sélecteur ou en effaçant le cookie. Correctif écarté pour l'instant : poser le cookie côté serveur (par exemple `/?langue=fr` qui écrit le cookie puis redirige), changement de conception (le serveur écrirait un cookie, la règle « aucune chaîne de requête » de l'amendement 8 serait à revoir) disproportionné pour une démo.
   - **B2, accepté** : un sous-domaine voisin (cookie posé avec un `Domain=` parent) ou un attaquant réseau avant HSTS (ou tant que HSTS est sans `includeSubDomains`, étape 1, `max-age=300`, de `docker/nginx/prod/en-tetes.inc.template`) peut fixer `langue=ja`. Effet limité à la langue de l'accueil : la valeur est validée par `Langue::tryFrom`, jamais renvoyée dans une réponse ni journalisée. Le préfixe `__Host-` l'éliminerait en HTTPS, mais un cookie `__Host-` exige `Secure` et ne fonctionne donc pas en dev HTTP (`http://localhost:8000`) ; écarté pour garder un seul nom de cookie partout.

## 9. Questions à l'utilisatrice

**Réponses du 2026-12-08** : l'utilisatrice a retenu les huit recommandations telles quelles ; la réponse retenue figure sous chaque question.

1. **Adresses** : français sans préfixe, `/en/…` et `/ja/…` pour les autres langues ? — *Recommandé : oui.*
   - **Retenu : oui** — français sans préfixe, `/en/…` et `/ja/…`.
2. **Chemins traduits** (`/en/cart` au lieu de `/en/panier`) ? — *Recommandé : non, segments français sous le préfixe (le site est en `noindex`).*
   - **Retenu : non** — segments de chemin français sous le préfixe (`/en/panier`).
3. **Détection de la langue du navigateur** : redirection de la seule page d'accueil vers `/en/` ou `/ja/` selon le navigateur, avec un cookie `langue` qui retient un choix explicite ? — *Recommandé : oui (sinon aucune détection, sélecteur seul).*
   - **Retenu : oui, option (b)** — redirection de la seule page d'accueil selon `Accept-Language`, cookie `langue` qui retient un choix explicite.
4. **Noms et descriptions des pianos** : traduits en anglais et en japonais (colonnes par langue, saisies dans le back-office, repli sur le français), et nom des lignes de commande conservé dans la langue de la commande ? — *Recommandé : oui.*
   - **Retenu : oui** — colonnes par langue saisies en back-office, repli sur le français, snapshot `OrderItem` dans la langue de la commande.
5. **Pages légales** : traduites en entier, avec la mention « seule la version française fait foi » ? — *Recommandé : oui.*
   - **Retenu : oui** — un gabarit par langue, avertissement « seule la version française fait foi ».
6. **Qui traduit** : Claude rédige l'anglais et le japonais, vous relisez l'anglais, et le japonais est signalé comme « non relu par un locuteur natif » ? — *Recommandé : oui.*
   - **Retenu : oui** — Claude traduit, l'utilisatrice relit l'anglais, japonais signalé « non relu par un locuteur natif ».
7. **Back-office** : reste uniquement en français ? — *Recommandé : oui.*
   - **Retenu : oui** — back-office en français seulement.
8. **Prix** : toujours en euros dans les trois langues, sans conversion, au format de chaque langue (`€16,500.00` en anglais et en japonais) ? — *Recommandé : oui.*
   - **Retenu : oui** — euros seulement, sans conversion, format propre à chaque langue, filtre `prix` en arithmétique entière.
