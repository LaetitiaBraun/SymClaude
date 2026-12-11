# 0011 — Pianos droits et filtre par catégorie

[Retour à l'accueil](../../../README.md)

- **Date :** 2026-12-11
- **Statut :** acceptée le 2026-12-11 (toutes les recommandations du § 12 retenues par l'utilisatrice)
- **Auteur :** agent `architecte`
- **Liens :** ADR 0001 (UUIDv7), 0003 (snapshot `OrderItem`), 0004 (catégories), 0007 (back-office), 0009 (préproduction, `app:demo:installer`, stock remis toutes les heures, quota), 0010 (internationalisation, routes localisées, `hreflang`, redirection de l'accueil) ; `.claude/MEMORY.md` (catalogue, données de démo, images 3D, son des pianos, clavier jouable)

## Contexte

Le 2026-12-02, l'utilisatrice avait limité la démo à **une seule catégorie, « Pianos à queue »**. Le 2026-12-11, elle révise ce choix et ajoute les **pianos droits**, avec trois décisions déjà prises :

1. un **filtre par catégorie** dans le catalogue public (ni sections, ni liste mélangée sans filtre) ;
2. des **images 3D des pianos droits dans le même style** que celles des pianos à queue (rendu GD en perspective, fond sombre, aucun texte, déterministe, couleur de caisse selon la finition) ;
3. **autant de pianos droits que de pianos à queue** dans la démo (12, dont 1 inactif), traduits en anglais et en japonais, marques fictives.

État constaté dans le dépôt le 2026-12-11 (branche `fix/ci-audit-importmap`, après l'étape 14) :

- **Catégorie** (ADR 0004 et 0010) : `Category` a `id` (UUIDv7, aléatoire, y compris dans la démo), `name` unique, `nameEn`, `nameJa` ; ni slug, ni ordre, ni attribut de forme. `Product.category` obligatoire, `RESTRICT`.
- **Catalogue** : `CatalogueController::index()` (`/`, `app_catalogue`) reçoit `CatalogueQuery` (`page`, `#[MapQueryString]`, 404 si invalide) et appelle `ProductRepository::findActivePaginated($page, 12)` (jointure de la catégorie, tri par nom puis id) ; 404 si la page dépasse le nombre de pages (la première peut être vide).
- **Langues** : `LangueExtension` reconstruit l'URL de la page dans une autre langue avec `_route`, `_route_params` et une **liste blanche de paramètres de requête** (`PARAMETRES_DE_REQUETE_AUTORISES = ['page']`). `RedirectionAccueilSubscriber` ne redirige que `/` **sans chaîne de requête**.
- **Son** : `VoixDePiano::longueurEnCm()` lit la première occurrence de « NNN cm » de la description française, bornée à **[140, 310]** (sinon une valeur dérivée de l'identifiant dans [150, 280]) ; fonction Twig `longueur_piano`, utilisée par la carte du catalogue (`piano-son`) et le clavier jouable (`_clavier.html.twig`). `assets/audio/piano.js`, `profil(longueurCm)` : fondamentale, déclin, nombre de partiels et affaiblissement selon la longueur. Une cote de piano droit (« 121 cm ») serait **ramenée à 140** et sonnerait comme un petit crapaud.
- **Images** : `ProductImageGenerator::generate(int $lengthCm, string $finish)` (1 026 lignes, dessin d'un piano à queue uniquement), `PianoCamera` (azimut, plongée et distance déjà paramétrables au constructeur), `PianoCanvas` (primitives : `polygon`, `line`, `box`, `prism`…). Appelé par `AppStory` (hors environnement de test) et `InstallateurDeDemo`.
- **Démo** : `CatalogueDeDemo` (une constante `CATEGORIE` + traductions, 12 pianos `PIANOS`, **le rang est la position dans la liste**) ; `PianoDeDemo` (type, longueur, finition, prix en centimes, stock, actif, rang, noms en/ja ; description par langue avec « NNN cm ») ; `IdentifiantDeDemo::uuidV7($cle, $rang)` (horodatage = base + rang secondes, partie aléatoire = SHA-256 de la clé) ; commandes de démo aux rangs 0 à 3 avec leurs propres clés (aucune collision : la clé diffère). `InstallateurDeDemo` est idempotent (piano existant ignoré, traductions vides complétées) et cherche la catégorie **par son nom français** ; `ReinitialisationStockDeDemo` parcourt `CatalogueDeDemo::pianos()`.
- **Textes** propres aux pianos à queue (`messages+intl-icu.{fr,en,ja}.yaml`) : `titre_defaut` (« Maison Clavier — Pianos à queue »), `catalogue.titre` (« Nos pianos à queue »), `catalogue.intro` (« Du crapaud au grand queue de concert… »), `catalogue.image.alt` (« Piano à queue {nom} », aussi utilisé pour les lignes de commande), `panier.decouvrir` (« Découvrir nos pianos à queue »). Les pages légales ne mentionnent pas les pianos à queue.
- **Back-office** : la liste des pianos a déjà un filtre `EntityFilter` par catégorie ; le tableau de bord compte les pianos par catégorie.

## Décision

### 1. Forme du filtre dans l'URL

**Options pour le transport**

| Option | Pour | Contre |
|--------|------|--------|
| A. Paramètre de requête `?categorie=…` dans `CatalogueQuery` | Une seule route `app_catalogue` ; validation par le DTO existant (`#[MapQueryString]`, 404 si invalide, conforme à CLAUDE.md § 5) ; se combine naturellement avec `page` ; `RedirectionAccueilSubscriber` laisse déjà passer toute URL avec chaîne de requête ; aucun changement de `routes.yaml` ni d'`access_control` | Le paramètre doit être ajouté à la liste blanche de `LangueExtension` |
| B. Segment de route `/categorie/{categorie}` | URL plus « propre » ; `_route_params` conservé par le sélecteur sans liste blanche | Deuxième route du catalogue (ou route à paramètre facultatif) ; liens de pagination à dédoubler ; aucun gain réel (site en `noindex`, ADR 0009) |

**Options pour l'identifiant de catégorie**

| Option | Pour | Contre |
|--------|------|--------|
| a. UUID (`?categorie=0193…`) | Aucune migration | Illisible ; **instable** : les catégories de démo ont des identifiants aléatoires (différents entre dev, test et préproduction, et changés à chaque `doctrine:fixtures:load`), alors que la stabilité des liens de démo est une exigence déjà exprimée (MEMORY, « Identifiants de démo stables ») ; on ne peut pas forcer après coup l'identifiant de la catégorie déjà installée en préproduction |
| b. **Slug** (`?categorie=pianos-droits`) | Lisible, stable d'une installation à l'autre, indépendant de l'identifiant | Colonne `category.slug` (migration), saisie en back-office, unicité, règle « ne change pas au renommage » |
| c. Nom traduit dans l'URL | — | Change avec la langue et au renommage ; caractères japonais à encoder |

**Recommandation : A + b**, soit `/?categorie=pianos-droits`, `/en/?categorie=pianos-droits`, `/ja/?categorie=pianos-droits&page=2`.

- **Slug** : `category.slug VARCHAR(100) NOT NULL`, unique (`UNIQ_CATEGORY_SLUG`), **toujours en français ASCII**, sous les préfixes `/en/` et `/ja/` aussi (cohérent avec les segments de chemin français de l'ADR 0010 § 1). Contraintes : `NotBlank`, `Length(max: 100)`, `Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')`, `UniqueEntity`. Proposé en back-office à partir du nom français (`SlugField` d'EasyAdmin, verrouillé en modification) ; **jamais recalculé au renommage** (les liens partagés survivent). Repli côté serveur : si le slug est vide à la création, `AsciiSlugger` le calcule depuis le nom français.
- **`CatalogueQuery`** gagne `public ?string $categorie = null` avec `#[Assert\Length(max: 100)]` et la même `Regex` : une valeur mal formée donne déjà un 404 par `#[MapQueryString]`, sans requête SQL.
- **Résolution** : le contrôleur reste maigre — `CategoryRepository::findOneBySlug()` (simple recherche par critère) ; **slug bien formé mais inconnu : 404** (même traitement qu'une page hors bornes ; pas de page 200 qui ressemble à l'accueil). **Catégorie connue sans piano actif : 200** avec la liste vide et le message « Aucun piano dans cette catégorie pour le moment. » (un lien gardé après la désactivation du dernier piano ne doit pas devenir une erreur).
- **Pagination** : `ProductRepository::findActivePaginated(int $page, int $perPage, ?Category $categorie = null)` ; 12 par page, nombre de pages calculé **sur l'ensemble filtré**, 404 au-delà (la page 1 peut être vide, comme aujourd'hui) ; les liens « précédent / suivant » gardent `categorie`. Tri inchangé (nom puis id).
- **« Tous les pianos »** : absence du paramètre (`/`), vue par défaut, tri par nom. L'accueil `/` ne change pas d'adresse ni de comportement (redirection selon `Accept-Language` comprise).
- **Langues** : ajouter `categorie` à `LangueExtension::PARAMETRES_DE_REQUETE_AUTORISES` (le sélecteur et les liens `hreflang` gardent alors le filtre et la page). Comme `page`, la valeur recopiée n'est jamais interprétée par l'extension : le générateur d'URL l'encode.
- **Redirection de l'accueil** : inchangée ; `/?categorie=…` a une chaîne de requête, donc n'est jamais redirigée (comportement actuel de `/?page=2`). Un test le fige.
- **Cache et `Vary`** : aucun cache de page (ADR 0010, contexte) ; l'URL porte le filtre, donc rien à ajouter. `Vary: Accept-Language, Cookie` reste réservé à la réponse de redirection de `/`.

### 2. Composant du filtre

**Options** : (a) **liens simples** rendus côté serveur ; (b) `<select>` + bouton « Filtrer » (formulaire GET) ; (c) composant Live.

**Recommandation : (a)**, sans JavaScript ni composant Live (le filtre n'est pas le panier, CLAUDE.md § 4.2 ne s'applique pas) ; Turbo Drive accélère déjà la navigation.

- `<nav class="filtre-categories" aria-label="{{ 'catalogue.filtre.libelle'|trans }}">` contenant une liste : « Tous les pianos » puis une entrée par catégorie **ayant au moins un piano actif** (`CategoryRepository::findAvecPianosActifs()`, une requête, `EXISTS`), triées par **nom français** (ordre identique dans les trois langues ; pas de colonne d'ordre, conformément à l'ADR 0004), libellé par `getLocalizedName()` avec l'attribut `lang` de `getLangueDuNom()` (comme les noms de pianos).
- Entrée courante : `aria-current="page"` (et style distinct, pas seulement la couleur) ; c'est un vrai lien, utilisable au clavier, sans état caché.
- Le filtre n'est **pas affiché s'il n'y a qu'une catégorie** à proposer (repli propre si l'utilisatrice désactive tous les pianos droits).
- Une catégorie vide atteinte par URL directe n'apparaît pas dans la liste ; « Tous les pianos » reste alors sans `aria-current`, et le titre de la page indique la catégorie.
- Titres : vue « Tous » → `catalogue.titre` généralisé (§ 7) ; vue filtrée → nom traduit de la catégorie en `<h1>` et dans le titre d'onglet (`catalogue.titre_onglet_categorie` : « {categorie} — Maison Clavier »).
- **Fiche d'un piano** : un lien de retour « ← {catégorie} » vers la liste filtrée (fil d'Ariane minimal, sans JavaScript) — recommandé, à valider (§ 12, question 6).

### 3. Distinguer un piano droit d'un piano à queue (image et son)

L'image de démo n'a pas besoin de la base : `PianoDeDemo` porte déjà ses données. Seul le **son** (carte du catalogue et clavier jouable) doit savoir, à l'exécution, quelle est la forme d'un piano quelconque, y compris saisi en back-office.

| Option | Pour | Contre |
|--------|------|--------|
| A. Lire « hauteur » / « de haut » dans la description | Aucune migration | Fragile : dépend de la rédaction française d'un texte libre ; un piano saisi en back-office sans ce mot sonne faux sans que rien ne le signale |
| B. Déduire de la cote : « NNN cm » < 140 ⇒ droit | Aucune migration, aucun champ | Implicite (« magique ») ; ambigu autour de 140 cm ; aucune forme pour un piano sans cote |
| C. **Énumération `forme` sur `Category`** (`queue`, `droit`) | Explicite, une seule saisie par catégorie ; respecte le choix du 2026-12-02 « pas de caractéristiques supplémentaires sur `Product` » ; la catégorie *est* la forme dans ce catalogue | Migration ; un champ de plus dans le formulaire de catégorie ; une future catégorie transversale (« Occasions ») mélangerait les formes |
| D. Énumération `forme` sur `Product` | La plus juste au niveau du piano | Contredit le choix du 2026-12-02 ; redondant avec la catégorie ; une saisie de plus par piano |
| E. Déduire du nom de la catégorie | Aucune migration | Casse au renommage ; dépend d'une chaîne française |

**Recommandation : C.**

- Enum `App\Enum\FormeDePiano: string` (`Queue = 'queue'`, `Droit = 'droit'`), libellé français pour le back-office (méthode `libelle()`, back-office en français seulement, ADR 0010).
- `Category::$forme` : `#[ORM\Column(length: 16, enumType: FormeDePiano::class)]`, NOT NULL, initialisée à `FormeDePiano::Queue` dans la déclaration de la propriété ; getter et setter (une catégorie peut être corrigée : seul le son en dépend).
- **La cote reste dans la description** (« NNN cm ») : c'est la longueur d'un piano à queue, la **hauteur** d'un piano droit. Aucun champ de dimension, comme décidé le 2026-12-02.
- `VoixDePiano` : nouvelle méthode `voix(Product): array{forme: string, cote: int}` (ou petit objet `readonly`) ; bornes par forme : queue **[140, 310]** (inchangé), droit **[100, 140]** ; valeur par défaut dérivée de l'identifiant : queue [150, 280] (inchangé), droit [110, 132]. La forme vient de `$product->getCategory()->getForme()` (la catégorie est déjà jointe dans la liste ; une requête de plus au plus sur la fiche).
- Twig : `voix_piano(product)` remplace `longueur_piano` (deux gabarits) ; attributs `data-piano-son-cote-value` / `data-piano-son-forme-value` et `data-clavier-cote-value` / `data-clavier-forme-value` (noms français, comme l'existant). Si l'on préfère ne rien renommer, garder `longueur_piano` et ajouter `forme_piano` ; le choix est laissé à `dev-symfony`, sans impact fonctionnel.
- **Repli B en secours** : si l'utilisatrice refuse toute migration, B est l'option acceptable (seuil 140 cm, documenté dans `VoixDePiano`) ; le slug du § 1 demanderait de toute façon une migration, donc les deux colonnes iraient dans la même.

### 4. Rendu 3D du piano droit

**Organisation du code.** `ProductImageGenerator` reste le **point d'entrée unique** et gagne un paramètre facultatif : `generate(int $coteCm, string $finish, FormeDePiano $forme = FormeDePiano::Queue)`. Le dessin du piano droit va dans une nouvelle classe `App\Demo\DessinPianoDroit` (≈ 400 à 500 lignes) ; ce qui est commun est extrait sans changer une seule valeur : fond et halo (`drawBackground`), couleurs de finition (`FINISHES`, `finishColors`), laque (`lacquer`), clavier vu en perspective (`drawKeyboard` paramétré par sa profondeur et son origine), suréchantillonnage et écriture JPEG. `PianoCamera` et `PianoCanvas` sont réutilisés **sans modification** (azimut, plongée et distance sont déjà des paramètres). Alternative écartée : dupliquer le fichier de 1 026 lignes (deux copies du fond, de la laque et du clavier à tenir alignées).

**Géométrie** (repère de `PianoCamera` : x vers les aigus, y vers l'arrière, clavier à y < 0, z vers le haut ; cm) :

- **Caisse** : largeur 150 (x 0 → 150), profondeur 38 (y 0 → 38), hauteur = cote H (z 0 → H) ; **joues** latérales qui descendent jusqu'au sol.
- **Clavier en saillie** : touches et joues de clavier de y = −24 à 0, plancher de clavier à z = 66, touches à z = 74 (mêmes constantes que le piano à queue, même dessin des touches) ; **cylindre** (couvercle du clavier, relevé) au-dessus et en retrait.
- **Panneau supérieur** de z ≈ 80 à H − 4 avec **pupitre** : une tablette inclinée (≈ 15°) à z ≈ 92–100, qui sert de repère visuel au piano droit ; **couvercle supérieur** fermé, légère saillie et joint fin (pas de vue sur les marteaux : complexité non justifiée).
- **Panneau inférieur** en retrait (y ≈ 3) de z ≈ 8 à 62 ; **trois pédales** en laiton à z ≈ 6, centrées (x ≈ 62, 75, 88), sur une plinthe.
- **Appuis selon la hauteur** (déterministe) : H < 112 → **console** sur deux **pieds** galbés libres sous les joues de clavier ; H ≥ 112 → **consoles** (montants verticaux sous le clavier) posées sur des **sabots** au sol (« toe blocks »).
- **Proportions** : seule la hauteur du panneau supérieur varie avec H ; largeur, clavier et pédales constants (comme pour la largeur de la caisse du piano à queue).
- **Couleur de caisse** selon la finition, mêmes mots-clés (noir, ébène, noyer, acajou, palissandre, blanc) ; mêmes reflets de laque.

**Caméra et cadrage.** Le piano droit doit montrer sa face (clavier, pupitre, pédales) : valeurs de départ **azimut ≈ 32°, plongée ≈ 14°**, même distance de perspective ; à régler à l'œil par `dev-symfony`, puis figées en constantes. Cadrage comme `fitCamera` : échelle de référence calculée pour H = 135, les petits pianos agrandis de 10 % au plus, sans sortir du cadre (marge de 5 %), centre vertical à 52 % de l'image. Ordre de tracé (algorithme du peintre) : fond, ombre au sol, panneau inférieur et pédales, pieds ou consoles, joue gauche (loin), face, clavier, cylindre, pupitre, joue droite (proche), dessus.

**Tests** (`tests/Unit/Demo/`) :

- **non-régression des pianos à queue** : empreinte SHA-256 des JPEG de deux pianos à queue (148 cm noir, 275 cm acajou) relevée **avant** l'extraction du code commun, puis comparée (même image Docker de dev en local et en CI ; si GD change de version, l'empreinte est à renouveler, ce qui sera dit dans le test) ;
- **déterminisme** du piano droit (deux générations identiques) ;
- **format** : JPEG 1200×900 ;
- **cadrage** : pour H ∈ {105, 121, 135}, les coins de l'image ont la couleur du fond et le centre ne l'a pas (le piano est dans le cadre et visible) ;
- **finition** : la couleur dominante de la caisse change entre « noir laqué » et « blanc laqué ».

Limiter les jeux de données à 3 ou 4 générations par test (chaque image coûte un dessin 3600×2700).

### 5. Son d'un piano droit

Dans `assets/audio/piano.js`, `profil(cote, forme = 'queue')` :

- **queue** : calcul actuel inchangé (aucune différence audible pour les pianos existants) ;
- **droit** : t = (H − 100) / 40 borné à [0, 1] ; **longueur équivalente** l = 140 + 60·t (un droit de 135 cm sonne comme un petit quart de queue, ce qui correspond à la longueur de ses cordes graves) pour la fondamentale et le nombre de partiels ; **déclin × 0,75** (son plus court) ; affaiblissement des harmoniques diminué de 0,15 (attaque un peu plus directe, plus « sec ») ; réverbération synthétique inchangée.

`jouerArpege()` et `jouerNote()` reçoivent la forme ; le clavier jouable de la fiche joue donc aussi un piano droit « plus sec » (cohérence entre survol et clavier). Le réglage fin se fait **à l'oreille par l'utilisatrice** (le test automatique ne vérifie que les bornes, dans `VoixDePianoTest`).

**Comportements inchangés** : son au survol seulement sur les cartes du catalogue, bouton son coupé par défaut, clavier de 4 octaves et ses touches, noms de notes par langue (décisions du 2026-12-04 et du 2026-12-09).

### 6. Démo

**Catégories** (`CatalogueDeDemo::categories()`, petites données pures `CategorieDeDemo` : slug, noms fr/en/ja, forme) :

| Slug | Français | Anglais | Japonais | Forme |
|------|----------|---------|----------|-------|
| `pianos-a-queue` | Pianos à queue | Grand pianos | グランドピアノ | queue |
| `pianos-droits` | Pianos droits | Upright pianos | アップライトピアノ | droit |

**Types de pianos droits** (`PianoDeDemo::TYPES`, à compléter) :

| Français | Anglais | Japonais | Hauteurs |
|----------|---------|----------|----------|
| Console | Console piano | コンソールピアノ | 105–112 cm |
| Piano droit d'étude | Studio upright | スタジオアップライトピアノ | 112–121 cm |
| Piano droit professionnel | Professional upright | プロフェッショナルアップライトピアノ | 122–127 cm |
| Piano droit de concert | Concert upright | コンサートアップライトピアノ | 130–135 cm |

**Douze pianos droits** (rangs **12 à 23**, ajoutés **après** les douze pianos à queue ; finitions toutes déjà connues de `FINITIONS` et de `FINISHES`) :

| Rang | Nom (fr = en sauf mention) | Japonais | Type | Hauteur | Finition | Prix (centimes) | Stock | Actif |
|------|----------------------------|----------|------|---------|----------|-----------------|-------|-------|
| 12 | Montclair C108 | モンクレール C108 | Console | 108 | noyer satiné | 429_000 | 5 | oui |
| 13 | Harmonia Bellevue Menuet 110 | ハルモニア・ベルヴュー メヌエット 110 | Console | 110 | blanc laqué | 489_000 | 4 | oui |
| 14 | Atelier Kerlouan K114 | アトリエ・ケルーアン K114 | Piano droit d'étude | 114 | noir laqué brillant | 559_000 | 6 | oui |
| 15 | Maison Valdorne Solfège 116 | メゾン・ヴァルドルヌ ソルフェージュ 116 | Piano droit d'étude | 116 | acajou verni | 629_000 | 3 | oui |
| 16 | Montclair M118 | モンクレール M118 | Piano droit d'étude | 118 | noir laqué brillant | 690_000 | 0 | oui |
| 17 | Orfèvre & Fils Atelier 121 | オルフェーヴル・エ・フィス アトリエ 121 | Piano droit d'étude | 121 | noyer satiné | 849_000 | 2 | oui |
| 18 | Harmonia Bellevue HB123 | ハルモニア・ベルヴュー HB123 | Piano droit professionnel | 123 | noir laqué brillant | 990_000 | 3 | oui |
| 19 | Atelier Kerlouan K125 | アトリエ・ケルーアン K125 | Piano droit professionnel | 125 | palissandre poli | 1_190_000 | 2 | oui |
| 20 | Maison Valdorne Nocturne 126 | メゾン・ヴァルドルヌ ノクターン 126 | Piano droit professionnel | 126 | noyer ancien satiné | 1_390_000 | 1 | oui |
| 21 | Montclair M131 | モンクレール M131 | Piano droit de concert | 131 | noir laqué brillant | 1_690_000 | 2 | oui |
| 22 | Orfèvre & Fils Prestige 132 | オルフェーヴル・エ・フィス プレステージ 132 | Piano droit de concert | 132 | ébène poli | 2_290_000 | 1 | oui |
| 23 | Atelier Kerlouan K112 Patrimoine (série épuisée) ; en : … Patrimoine (discontinued series) | アトリエ・ケルーアン K112 パトリモワーヌ（販売終了モデル） | Piano droit d'étude | 112 | acajou ciré | 390_000 | 0 | non |

Comme pour les pianos à queue : un piano en rupture (rang 16) et un inactif (rang 23). Prix réalistes pour des instruments neufs (4 290 € à 22 900 €), toujours en centimes entiers.

**Descriptions** (`PianoDeDemo::description()` selon la forme ; la cote reste écrite « NNN cm » pour `VoixDePiano`) :

- fr : « Piano droit d'étude de 116 cm de haut, finition acajou verni. Instrument de facture soignée, mécanique réglée en atelier et livré accordé. Garantie 5 ans. »
- en : « Studio upright, 116 cm high, varnished mahogany finish. A carefully crafted instrument: … »
- ja : « スタジオアップライトピアノ、高さ116cm、仕上げはニス仕上げのマホガニーです。… »

Les descriptions des pianos à queue ne changent pas d'un caractère.

**Structure** : `PianoDeDemo` gagne la forme (ou la catégorie de démo) et `longueurCm` devient `coteCm` ; `CatalogueDeDemo::pianos()` renvoie les 24 pianos, **la liste des 12 pianos à queue n'est ni réordonnée ni modifiée** (le rang est la position : déplacer une ligne changerait l'UUID, donc l'URL).

**Identifiants stables** : rangs 12 à 23 pour les pianos droits ; l'unicité vient déjà de la clé (nom), le rang ne règle que l'ordre chronologique des UUIDv7 ; les rangs 0 à 3 des commandes de démo ont d'autres clés, aucune collision. Test de garde : les 12 UUID actuels des pianos à queue sont **figés en dur** dans un test (`CatalogueDeDemoTest`) ; noms uniques, rangs uniques et consécutifs, slugs uniques, chaque piano rattaché à une catégorie connue, chaque type et chaque finition traduits.

**Identifiants des catégories** : laissés aléatoires (le slug assure la stabilité des liens). Les forcer serait impossible pour la catégorie déjà installée en préproduction.

**Installation** (`InstallateurDeDemo`, idempotent, sans toucher aux pianos existants) :

- pour chaque catégorie de démo : recherche **par slug, puis par nom français** (installation antérieure à cette ADR) ; création si absente ; complétion des traductions vides comme aujourd'hui ; le slug et la forme de la catégorie existante sont posés par la migration (§ 8), l'installateur ne les réécrit pas ;
- pour chaque piano : existant → ignoré (traductions vides complétées, comme aujourd'hui) ; absent → créé dans sa catégorie avec l'image de sa forme ;
- en préproduction, après déploiement et migration : `app:demo:installer` crée **1 catégorie et 12 pianos**, ignore les 12 pianos à queue ; à ajouter à la procédure de `docs/devops/vps-preprod.md`.
- `ResultatInstallationDeDemo` : compteurs inchangés.

**Fixtures** (`AppStory`) : deux catégories (`CategoryFactory` avec `slug` et `forme`), 24 pianos ; commandes de démo de client1 inchangées (elles ne portent que sur des pianos à queue ; leurs identifiants et leur contenu ne bougent pas).

**Stock remis toutes les heures** (`ReinitialisationStockDeDemo`) : couvre automatiquement les pianos droits (il parcourt `CatalogueDeDemo::pianos()`). **Quota** de 3 exemplaires payés par compte sur 24 h et plafond de 2 par ligne (ADR 0009) : indépendants de la catégorie, inchangés.

### 7. Textes à généraliser (trois langues)

| Clé | Français proposé | Anglais proposé | Japonais proposé |
|-----|------------------|-----------------|------------------|
| `titre_defaut` | Maison Clavier — Pianos à queue et pianos droits | Maison Clavier — Grand and Upright Pianos | Maison Clavier — グランドピアノとアップライトピアノ |
| `catalogue.titre` | Nos pianos | Our pianos | ピアノのご紹介 |
| `catalogue.intro` (vue « Tous ») | Du piano droit d'étude au grand queue de concert, chaque piano a sa fiche : description, prix et disponibilité. | From the studio upright to the concert grand, each piano has its own page: description, price and availability. | スタジオアップライトからコンサートグランドまで、各ピアノに専用ページがあります。説明、価格、在庫状況をご覧いただけます。 |
| `catalogue.intro_categorie` (vue filtrée, ICU `select` sur la forme) | queue : « Du crapaud au grand queue de concert… » (texte actuel) ; droit : « De la console au piano droit de concert… » | idem | idem |
| `catalogue.image.alt` | Piano {nom} | {nom} piano | ピアノ {nom} |
| `panier.decouvrir` | Découvrir nos pianos | Discover our pianos | ピアノを見る |
| nouvelles : `catalogue.filtre.libelle`, `catalogue.filtre.tous`, `catalogue.titre_onglet_categorie`, `catalogue.aucun_piano_categorie`, `catalogue.retour_categorie` | Catégories ; Tous les pianos ; {categorie} — Maison Clavier ; Aucun piano dans cette catégorie pour le moment. ; {categorie} | Categories ; All pianos ; {categorie} — Maison Clavier ; No piano in this category at the moment. ; {categorie} | カテゴリー ; すべてのピアノ ; {categorie} — Maison Clavier ; 現在このカテゴリーのピアノはありません。 ; {categorie} |

- **Texte alternatif neutre** (« Piano {nom} ») plutôt qu'une variante par forme : `_image.html.twig` sert aussi aux lignes de commande (snapshot `OrderItem`), qui ne connaissent pas la catégorie (et dont le produit a pu être supprimé).
- Les pages légales ne sont pas concernées (vérifié par recherche). Rechercher aussi « queue », « grand » et « グランド » dans `templates/` et `translations/` (emails compris) au moment de l'implémentation.
- L'anglais reste à relire par l'utilisatrice, le japonais « non relu par un locuteur natif » (ADR 0010 § 6).
- Garde-fous existants : `TraductionsCompletesTest`, `ClesDeTraductionFrancaisesTest`, `AucunTexteEnDurTest`, `lint:translations`, `debug:translation --only-missing`.

### 8. Schéma, workflow, événements

- **Une migration** (agent `migrations`), table `category` seulement :
  - `ADD forme VARCHAR(16) NOT NULL DEFAULT 'queue'` puis retrait du `DEFAULT` (le mapping n'en déclare pas : `doctrine:schema:validate` reste propre) ;
  - `ADD slug VARCHAR(100) DEFAULT NULL`, remplissage des lignes existantes (calcul par `AsciiSlugger` sur le nom français dans `up()`, suffixe `-2`, `-3`… en cas de collision), puis `NOT NULL` et index unique `UNIQ_CATEGORY_SLUG` ;
  - `down()` : suppression des deux colonnes.
  La catégorie « Pianos à queue » déjà présente (dev, préproduction) reçoit `forme = 'queue'` et `slug = 'pianos-a-queue'`.
- **Aucun changement** de `product`, `customer_order`, `order_item`, du workflow `order_process`, de ses transitions ni de ses abonnés (`completed.pay`, `completed.refund`).
- `docs/architecture/database-schema.md` et `overview.md` à mettre à jour (`redacteur-docs`).

### 9. Back-office

- **`CategoryCrudController`** : champ « Forme » (`ChoiceField` sur `FormeDePiano`, libellés français) et champ « Slug » (`SlugField` lié au nom, verrouillé en modification avec un message « changer le slug casse les liens partagés ») ; colonnes forme et slug dans la liste.
- **`ProductCrudController`** : rien à changer (le filtre par catégorie existe déjà). Facultatif : afficher la catégorie dans la liste si elle n'y est pas encore.
- Règles de l'ADR 0007 inchangées (contrôle d'accès, CSRF, catégorie supprimable si vide).

### 10. Invariants préservés

- Montants en **centimes entiers** (prix de démo en `int`, aucun `float`).
- **UUIDv7** pour toutes les entités ; identifiants déterministes des pianos de démo inchangés pour les 12 existants.
- **Snapshot `OrderItem`** inchangé (nom, image, prix unitaire dans la langue de la commande) ; aucune donnée de catégorie copiée.
- Transitions par le **workflow `order_process`** uniquement ; `PaymentGatewayInterface` non concernée.
- Pas de caractéristique supplémentaire sur `Product` (choix du 2026-12-02) : la forme est portée par la catégorie, la cote reste dans la description.
- Panier en session `[uuid => quantité]`, composants Live du panier : inchangés.
- CSP (ADR 0008) : aucun script ni style en ligne ajouté (le filtre est du HTML pur).

### 11. Découpage en lots, tests, risques

**Lots** (chacun suivi de `verificateur`) :

1. **Catégorie et filtre** — `dev-symfony` (enum `FormeDePiano`, `Category::$forme` et `$slug`, `CatalogueQuery`, dépôts, contrôleur, gabarit du filtre, `LangueExtension`, textes fr/en/ja, back-office des catégories) → `migrations` → `testeur` → `verificateur`.
2. **Image du piano droit** — `dev-symfony` (empreintes de non-régression relevées **avant** toute extraction, puis `DessinPianoDroit`, paramètre `forme` de `generate()`) → `testeur` → `verificateur` ; contrôle visuel des images par l'utilisatrice.
3. **Son** — `dev-symfony` (`VoixDePiano`, fonction Twig, `piano.js`, deux contrôleurs Stimulus) → `testeur` → `verificateur` ; écoute par l'utilisatrice.
4. **Démo** — `dev-symfony` (`CatalogueDeDemo`, `PianoDeDemo`, `InstallateurDeDemo`, `AppStory`) → `testeur` → `verificateur` ; rechargement de la démo en dev ; puis `redacteur-docs` (schéma, vue d'ensemble, procédure de préproduction, README si besoin).

`auditeur-securite` n'est pas indispensable (un paramètre de requête validé par expression régulière, aucune nouvelle surface d'écriture publique) ; un passage court sur le lot 1 reste possible si l'utilisatrice le souhaite.

**Tests à écrire**

- Unitaires : `CatalogueQuery` (slug valide, mal formé, trop long) ; `FormeDePiano` ; `Category` (forme par défaut `queue`) ; `VoixDePiano` (bornes par forme, défaut par forme, piano à queue inchangé) ; `CatalogueDeDemoTest` (UUID figés des 12 pianos à queue, unicité des noms, rangs, slugs ; traductions des types et finitions) ; `PianoDeDemo` (descriptions droites dans les 3 langues contiennent « NNN cm ») ; images (§ 4).
- Intégration : `ProductRepository::findActivePaginated()` filtré (inactifs exclus, autre catégorie exclue, compte paginé) ; `CategoryRepository::findAvecPianosActifs()` (catégorie vide ou ne contenant que des inactifs exclue) ; `InstallateurDeDemo` sur une base qui contient déjà la catégorie et les 12 pianos à queue d'avant (1 catégorie et 12 pianos créés, rien de modifié, seconde exécution sans effet) ; `ReinitialisationStockDeDemo` sur un piano droit ; `AppStoryTest` (2 catégories, 24 pianos) ; migration (`doctrine:migrations:migrate` puis `schema:validate`, slug `pianos-a-queue` sur la catégorie existante).
- Fonctionnels : filtre en fr/en/ja (`aria-current`, liens « Tous » et par catégorie, libellés traduits avec `lang`) ; pagination filtrée (liens qui gardent `categorie`, 404 au-delà) ; slug inconnu → 404, mal formé → 404, catégorie sans piano actif → 200 avec message ; filtre masqué avec une seule catégorie ; sélecteur de langue et `hreflang` qui gardent `categorie` et `page` ; `/?categorie=…` jamais redirigé selon `Accept-Language` (rappel : passer `HTTP_ACCEPT_LANGUAGE => 'fr'` à tout appel de `/`) ; attributs de voix sur les cartes (`forme`, `cote`) ; lien de retour de la fiche (si retenu) ; back-office : création d'une catégorie avec forme et slug, slug en double refusé.
- **Durée de la suite** (≈ 880 tests, 4 à 6 min) : environ 35 à 50 tests de plus ; les fixtures passent de 12 à 24 pianos (sans images en test), coût faible par test qui charge `AppStory` ; les tests d'images ajoutent quelques secondes. Estimation : + 3 à 6 %. À mesurer par `verificateur` ; garder le découpage en trois blocs de la suite.

**Risques**

- **Rang déplacé** dans `CatalogueDeDemo` → URL des pianos changées : couvert par le test des UUID figés.
- **Régression des images de piano à queue** pendant l'extraction du code commun : couverte par les empreintes relevées avant.
- **Rendu du piano droit décevant** (proportions, caméra) : réglage itératif, validation visuelle par l'utilisatrice avant le lot 4 (qui génère les 12 images).
- **Slug changé en back-office** → liens partagés cassés : champ verrouillé en modification, message explicite.
- **Collision de slug à la migration** (deux noms qui donnent le même slug) : suffixe numérique ; improbable avec une seule catégorie existante.
- **Son** : différence droit / queue trop faible ou trop forte : réglage à l'oreille, valeurs en constantes nommées dans `piano.js`.
- **Préproduction** : oublier `app:demo:installer` après le déploiement → pas de pianos droits (sans autre conséquence) ; à inscrire dans `vps-preprod.md`.

## Conséquences

- Le catalogue public devient filtrable sans JavaScript, avec des adresses lisibles et stables dans les trois langues ; l'accueil `/` ne change pas.
- `Category` gagne deux colonnes (`forme`, `slug`) et sa forme pilote le son ; `Product` ne change pas.
- La démo double (24 pianos, 2 catégories) ; les URL des 12 pianos à queue et des 4 commandes de démo survivent ; la préproduction se met à jour par `app:demo:installer`.
- Le générateur d'images est découpé (commun, piano à queue, piano droit) ; les images des pianos à queue restent identiques au pixel près.
- Une future catégorie qui mélange les formes (« Occasions », « Pianos numériques ») demanderait de revoir l'option C du § 3 (forme sur le produit) : ce n'est pas prévu.

## Alternatives écartées

- **Sections par catégorie sur une même page** et **liste mélangée sans filtre** : écartées par l'utilisatrice (2026-12-11).
- **Segment de route `/categorie/{slug}`** : deux routes ou un paramètre facultatif, pagination à dédoubler, sans bénéfice (site en `noindex`).
- **UUID de catégorie dans l'URL** : instable entre installations ; impossible à rendre déterministe pour la catégorie déjà installée en préproduction.
- **Composant Live ou `<select>` avec JavaScript pour le filtre** : complexité inutile ; des liens suffisent et restent accessibles.
- **Forme sur `Product`**, **lecture de « hauteur » dans la description**, **déduction depuis le nom de la catégorie** : voir § 3.
- **Champ de dimension (longueur / hauteur) sur `Product`** : contraire au choix du 2026-12-02 ; la description suffit.
- **Copie intégrale de `ProductImageGenerator` pour le piano droit** : duplication de 1 000 lignes.
- **Couvercle supérieur ouvert montrant la mécanique** : coût de dessin élevé pour un détail peu visible à 400×300.
- **Colonne d'ordre d'affichage des catégories** : tri par nom français suffisant pour deux catégories (ADR 0004).
- **Texte alternatif par forme** (« Piano droit {nom} ») : impossible pour les lignes de commande (snapshot sans catégorie).

## 12. Décisions à faire valider par l'utilisatrice

**Acceptée le 2026-12-11 :** l'utilisatrice retient toutes les recommandations (1 à 11), dont le titre long « Maison Clavier — Pianos à queue et pianos droits », le texte alternatif neutre « Piano {nom} », la liste des 12 pianos droits telle quelle et les quatre lots sans audit de sécurité obligatoire.

1. **Adresse du filtre** : paramètre de requête avec un slug français (`/?categorie=pianos-droits`, `/en/?categorie=pianos-droits`), plutôt qu'un UUID ou un segment de chemin ? — *Recommandé : oui (stable, lisible, une seule route).*
2. **Catégorie inconnue → 404 ; catégorie existante sans piano actif → page 200 avec « Aucun piano dans cette catégorie pour le moment. »** — *Recommandé : oui.*
3. **Vue par défaut « Tous les pianos »** sur `/` (tri par nom), filtre en liens simples sans JavaScript avec `aria-current`, filtre masqué s'il n'y a qu'une catégorie ? — *Recommandé : oui.*
4. **Forme du piano portée par la catégorie** (énumération `queue` / `droit` sur `Category`, une migration), la cote restant dans la description ? — *Recommandé : oui (option C) ; repli sans migration possible : cote < 140 cm = piano droit (option B), mais le slug du point 1 demande de toute façon une migration.*
5. **Son du piano droit** : registre selon la hauteur, résonance plus courte (× 0,75), attaque un peu plus directe, appliqué au survol **et** au clavier jouable ; comportements du son et du clavier inchangés par ailleurs ? — *Recommandé : oui, réglage final à votre oreille.*
6. **Lien de retour vers la catégorie** sur la fiche d'un piano (« ← Pianos droits ») ? — *Recommandé : oui.*
7. **Image du piano droit** : couvercle fermé, face visible (clavier, pupitre, pédales), pieds libres pour les consoles et consoles sur sabots au-delà de 112 cm, caméra plus frontale et plus basse que pour les pianos à queue ? — *Recommandé : oui, validation visuelle après le lot 2.*
8. **Liste des 12 pianos droits** (§ 6 : 4 types de « Console » à « Piano droit de concert », 105 à 135 cm, 4 290 € à 22 900 €, un en rupture, un inactif, mêmes marques fictives) ? — *Recommandé : oui, à corriger librement (noms, prix, finitions).*
9. **Textes généralisés** (§ 7), notamment le titre du site « Maison Clavier — Pianos à queue et pianos droits » (variante courte : « Maison Clavier — Pianos ») et le texte alternatif neutre « Piano {nom} » ? — *Recommandé : titre long, texte alternatif neutre.*
10. **Back-office** : forme et slug dans le formulaire des catégories (slug verrouillé en modification), rien d'autre ? — *Recommandé : oui.*
11. **Découpage en quatre lots** (catégorie et filtre ; image ; son ; démo et documentation), sans audit de sécurité obligatoire ? — *Recommandé : oui.*
