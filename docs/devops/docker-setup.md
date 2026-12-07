# Stack Docker (développement et images)

[Retour à l'accueil](../../README.md)

Cette page décrit la stack Docker de développement (`compose.yaml`) et les images construites à partir du `Dockerfile` à la racine. La préproduction (fichier `compose.prod.yaml`, images de production, sauvegardes) est décrite dans [vps-preprod.md](vps-preprod.md).

Les commandes se lancent depuis WSL, dans le dossier du clone (exemple : `~/SymClaude`).

## 1. Vue d'ensemble

Le projet Compose s'appelle `ecommerce-sandbox` (clé `name:` de `compose.yaml`). Cinq services :

| Service | Image | Rôle | Accès |
|---------|-------|------|-------|
| `nginx` | `nginx:1.30-alpine` (digest épinglé) | Serveur HTTP. Sert `public/`, transmet les scripts PHP à `php` | `http://localhost:8000` |
| `php` | build local, cible `dev` du `Dockerfile` (base `php:8.5-fpm`, digest épinglé) | php-fpm (écoute sur `php:9000` dans le réseau Docker). Exécute Symfony, Composer, la console et PHPUnit | pas de port publié |
| `database` | `mariadb:11.4` (digest épinglé) | MariaDB, volume `database_data` | `127.0.0.1:3316` |
| `phpmyadmin` | `phpmyadmin:5` (digest épinglé) | Interface web de la base | `http://localhost:8080` |
| `mailer` | `axllent/mailpit:v1.34.1` (digest épinglé) | Capture des emails (SMTP interne) et interface web | `http://localhost:8025` |

**Séparation Nginx / PHP-FPM :** Nginx ne contient pas de PHP. Il transmet les requêtes du front contrôleur `index.php` au service `php` via FastCGI (`fastcgi_pass php:9000`). Le code du projet est monté dans les deux conteneurs : `nginx` en lecture seule (`./:/var/www/html:ro`), `php` en lecture-écriture (`./:/var/www/html`).

Ordre de démarrage (`depends_on`) : `php` attend `database` en état `healthy` ; `phpmyadmin` attend aussi `database` ; `nginx` attend `php`.

### Dockerfile

Un seul `Dockerfile`, à la racine, multi-étapes (ADR 0009 § 3) :

| Étape | Rôle | Utilisée par |
|-------|------|--------------|
| `php-base` | PHP 8.5-fpm et extensions `intl`, `pdo_mysql`, `zip`, `gd`, `pcntl` | Base des autres étapes |
| `dev` | pcov, git, unzip, Composer, utilisateur aligné sur `HOST_UID` / `HOST_GID` | `compose.yaml` (`target: dev`) |
| `build` | Dépendances sans `--dev`, code, cache de production réchauffé, assets compilés | Étape intermédiaire |
| `prod` | Image `php` de production (php-fpm et worker), code non inscriptible | GitHub Actions, préproduction |
| `nginx-prod` | Image `nginx` de production (fichiers publics compilés seulement) | GitHub Actions, préproduction |

Le `.dockerignore` exclut `.git`, `var/`, `vendor/`, les secrets (`.env.local`, `secrets*.env`, `restic.env`, `deploiement.env`), les tests, la documentation et les uploads.

Après une modification du `Dockerfile`, reconstruire l'image de développement :

```bash
docker compose build php
docker compose up -d php
```

(`docker compose up -d --build` reconstruit aussi, mais reconstruit à chaque appel.)

### Ports

| Variable | Port par défaut | Service | Remarque |
|----------|-----------------|---------|----------|
| `NGINX_PORT` | `8000` | `nginx` | Site Symfony. Lié à `127.0.0.1` |
| `PHPMYADMIN_PORT` | `8080` | `phpmyadmin` | Lié à `127.0.0.1` (connexion automatique, base sans mot de passe fort) |
| `MAILPIT_UI_PORT` | `8025` | `mailer` | Interface web Mailpit, liée à `127.0.0.1`. Le SMTP (1025) n'est joignable que depuis le réseau Docker (`mailer:1025`) |
| `DB_PORT` | `3316` | `database` | Lié à `127.0.0.1` uniquement. 3306 et 3307 sont occupés par des MySQL Windows |

**Tous les ports sont publiés sur `127.0.0.1` uniquement**, et non sur `0.0.0.0` (audit de sécurité de l'étape 12, M2) : phpMyAdmin se connecte automatiquement à la base, et Mailpit affiche les emails de dev, dont les liens « mot de passe oublié ». Sous WSL2 avec Docker Desktop, `http://localhost:<port>` reste accessible depuis le navigateur Windows et depuis WSL.

> **Avertissement :** pour exposer volontairement un service sur le réseau local, remplacer `127.0.0.1:` par `0.0.0.0:` pour ce seul service, en connaissance de cause, puis annuler la modification. Ne jamais le faire pour `phpmyadmin`, `mailer` ni `database` sur un réseau non maîtrisé.

## 2. Prérequis

- Windows 11 avec WSL2 et une distribution Ubuntu.
- Docker accessible depuis WSL (poste de référence : Docker Desktop avec l'intégration WSL). Vérifier avec `docker compose version` depuis WSL.
- Le projet doit être cloné dans le système de fichiers Linux (`/home/...`), **jamais** sous `/mnt/c/...` (performances et droits des fichiers).

## 3. Premier démarrage

```bash
# 1. Cloner le dépôt dans WSL
cd ~
git clone <url-du-depot> SymClaude
cd ~/SymClaude

# 2. Créer le fichier local non versionné avec un secret propre au poste
echo "APP_SECRET=$(openssl rand -hex 32)" > .env.local

# 3. Construire et démarrer la stack
docker compose up -d --build

# 4. Installer les dépendances PHP (le dossier vendor/ n'est pas versionné)
docker compose exec php composer install

# 5. Contrôles
docker compose ps
docker compose exec php php bin/console about
```

Contrôles d'accès :
- `http://localhost:8000` : le site (catalogue) ;
- `http://localhost:8080` : phpMyAdmin ;
- `http://localhost:8025` : Mailpit.

> **Secret :** `APP_SECRET` ne doit jamais être committé. `.env.local` est ignoré par git. Un `APP_SECRET` vide affaiblit les jetons CSRF, les URL signées et le `remember_me`. Vérifier sans l'afficher : `grep -cE '^APP_SECRET=.+' .env.local` doit renvoyer `1`.

> **Important :** `.env.local` n'est pas récupérable depuis le dépôt : sur un autre poste, il faut le recréer (étape 2).

## 4. Variables et configuration

### Principe

- Il n'existe **pas de fichier `.env` pour Compose**. Les valeurs par défaut sont écrites dans `compose.yaml` sous la forme `${VAR:-défaut}`. Un démarrage sans surcharge fonctionne donc tel quel.
- Pour surcharger une variable Compose, passer un fichier avec `--env-file` à **chaque** commande `docker compose` :

```bash
docker compose --env-file .env.local up -d --build
docker compose --env-file .env.local ps
```

Sans `--env-file`, Compose ignore `.env.local` et repart des valeurs par défaut.

### Variables lues par `compose.yaml`

| Variable | Défaut | Effet |
|----------|--------|-------|
| `NGINX_PORT` | `8000` | Port publié de Nginx |
| `PHPMYADMIN_PORT` | `8080` | Port publié de phpMyAdmin |
| `MAILPIT_UI_PORT` | `8025` | Port publié de Mailpit |
| `DB_PORT` | `3316` | Port publié de MariaDB (sur `127.0.0.1`) |
| `DB_NAME` | `app` | Base créée dans MariaDB |
| `DB_USER` | `app` | Utilisateur applicatif MariaDB |
| `DB_PASSWORD` | `app_dev_password` | Mot de passe de `DB_USER`. **Valeur de dev uniquement** |
| `DB_ROOT_PASSWORD` | `root_dev_password` | Mot de passe root MariaDB. **Valeur de dev uniquement** |
| `HOST_UID` | `1000` | UID de l'utilisateur `app` dans le conteneur `php` (build arg) |
| `HOST_GID` | `1000` | GID de l'utilisateur `app` dans le conteneur `php` (build arg) |

Vérifier ses UID/GID WSL avec `id -u` et `id -g`. S'ils diffèrent de 1000, les déclarer dans `.env.local` (`HOST_UID=...`, `HOST_GID=...`) puis reconstruire l'image avec `--env-file .env.local`.

### Variables injectées dans le conteneur `php`

| Variable | Valeur par défaut dans `compose.yaml` |
|----------|---------------------------------------|
| `DATABASE_URL` | `mysql://${DB_USER}:${DB_PASSWORD}@database:3306/${DB_NAME}?serverVersion=11.4.0-MariaDB&charset=utf8mb4` |
| `MAILER_DSN` | `smtp://mailer:1025` |

Ces variables d'environnement ont priorité sur le `.env` de Symfony.

### Utilisateur du conteneur `php`

L'étape `dev` du `Dockerfile` crée l'utilisateur `app` (UID/GID issus de `HOST_UID` / `HOST_GID`) et configure php-fpm pour s'exécuter sous cet utilisateur. Les commandes `docker compose exec php ...` s'exécutent donc sous `app`.

### Configuration PHP et Nginx de développement

- `docker/php/conf.d/dev.ini` est monté en `zz-dev.ini` : `memory_limit = 512M`, `upload_max_filesize = 5M`, `post_max_size = 8M`, `date.timezone = Europe/Paris`, `display_errors = On`, `error_reporting = E_ALL`, OPcache avec `validate_timestamps = 1` et `revalidate_freq = 0`. `docker/php/conf.d/pcov.ini` (couverture) est monté à part.
- Limites d'envoi alignées sur la contrainte d'image du back-office (ADR 0007) : PHP `upload_max_filesize = 5M`, `post_max_size = 8M`, nginx `client_max_body_size 8m`.
- `docker/nginx/default.conf` : racine `public/`, bloc dédié `/uploads/products/`, front contrôleur `index.php` transmis à `php:9000`, tout autre fichier `.php` renvoie 404.
- Après modification de `dev.ini` (fichier monté) : `docker compose up -d --force-recreate php`.

Les images de production ont leur propre configuration (`docker/php/conf.d/prod.ini`, `docker/php/fpm/zz-prod.conf`, `docker/nginx/prod/`) : voir [vps-preprod.md](vps-preprod.md).

### Volume de données

`database_data` persiste les données MariaDB (`/var/lib/mysql`). Le volume est préfixé par le nom du projet (`ecommerce-sandbox_database_data`).

> **Attention :** `docker compose down -v` supprime le volume `database_data` et **efface toute la base** (migrations et fixtures sont à rejouer). Utiliser `docker compose stop` ou `docker compose down` (sans `-v`).

### Base de données de test

En environnement `test`, Doctrine ajoute le suffixe `_test` au nom de la base. Avec `DB_NAME=app`, les tests utilisent donc `app_test`. La base de dev `app` n'est jamais touchée par les tests.

L'utilisateur applicatif n'a, par défaut, de droits que sur `app`. Le script `docker/mariadb/init/01-test-database.sh`, monté dans `/docker-entrypoint-initdb.d/`, lui accorde `ALL PRIVILEGES` sur `<DB_NAME>\_test%`. Il ne s'exécute **que sur un volume vierge**. Sur un volume existant, appliquer le même droit une fois, sans rien supprimer :

```bash
docker compose exec database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "GRANT ALL PRIVILEGES ON \`app\_test%\`.* TO '"'"'app'"'"'@'"'"'%'"'"'; FLUSH PRIVILEGES;"'
```

(adapter `app` si `DB_NAME` / `DB_USER` ont été surchargés). Création et contrôle de la base de test :

```bash
docker compose exec php php bin/console doctrine:database:create --env=test --if-not-exists
docker compose exec php php bin/console doctrine:migrations:migrate -n --env=test
docker compose exec php php bin/console doctrine:schema:validate --env=test
# Contrôle : doit afficher app_test, jamais app
docker compose exec php php bin/console dbal:run-sql "SELECT DATABASE()" --env=test
```

## 5. Commandes courantes

Toutes les commandes Symfony, Composer et PHPUnit passent par le conteneur `php` :

```bash
# Composer
docker compose exec php composer install
docker compose exec php composer require <paquet>

# Console Symfony
docker compose exec php php bin/console about
docker compose exec php php bin/console lint:container

# Migrations (jamais de doctrine:schema:update --force)
docker compose exec php php bin/console make:migration
docker compose exec php php bin/console doctrine:migrations:migrate -n

# Données de démonstration (développement)
docker compose exec php php bin/console doctrine:fixtures:load -n

# Commandes d'exploitation (identiques à la préproduction, ADR 0009)
docker compose exec php php bin/console app:demo:installer          # catalogue de démo, sans compte, idempotent
docker compose exec php php bin/console app:demo:reinitialiser-stock
docker compose exec php php bin/console app:admin:creer <email> --aleatoire
docker compose exec php php bin/console app:comptes:purger-non-confirmes --jours=7 --dry-run

# Tests
docker compose exec php php bin/phpunit
```

`doctrine:fixtures:load` vide aussi `public/uploads/products/`. Les fixtures ne se chargent que dans `dev` et `test` (`GardeEnvironnement`).

Couverture de tests (extension `pcov`, installée dans l'image `dev` seulement ; `pcov.enabled=0` par défaut, activation à la demande) :

```bash
# Résumé dans le terminal
docker compose exec php php -d pcov.enabled=1 bin/phpunit --coverage-text --only-summary-for-coverage-text
# Rapport HTML (ouvrir var/coverage/index.html ; var/ est ignoré par git)
docker compose exec php php -d pcov.enabled=1 bin/phpunit --coverage-html var/coverage
```

Statut et journaux :

```bash
docker compose ps
docker compose logs -f nginx php
docker compose logs --tail=100 database
```

Rapports de violation de la CSP (dev, canal Monolog `csp`) : `var/log/csp.log` dans le conteneur `php`, ignoré par git.

```bash
docker compose exec php tail -n 20 var/log/csp.log
```

Arrêt et redémarrage :

```bash
docker compose stop              # arrêt propre, conteneurs conservés, données intactes
docker compose start             # relance les conteneurs arrêtés
docker compose up -d             # démarre la stack (après un redémarrage du poste, par exemple)
```

Reconstruction de l'image `php` (après modification du `Dockerfile` ou des `build args`) :

```bash
docker compose build php
docker compose up -d --build php
docker compose build --no-cache php    # reconstruction complète si nécessaire
```

Ouvrir un shell dans le conteneur `php` : `docker compose exec php bash`.

## 6. Uploads et médias

| Dossier | Origine | Servi par | Versionné |
|---------|---------|-----------|-----------|
| `public/uploads/products/` | VichUploaderBundle (`upload_destination`, `uri_prefix: /uploads/products`) | Nginx, bloc dédié `location /uploads/products/` | Seul `.gitkeep` est versionné ; les images sont ignorées |
| `public/media/cache/` | LiipImagineBundle (`web_root: public`, `cache_prefix: media/cache`) | Nginx : le fichier est servi s'il existe, sinon généré par Symfony | Ignoré (`/public/media/`) |

En base, seul le nom du fichier est stocké (`imageFilename`, `VARCHAR(255)`), jamais le binaire.

## Sécurité HTTP : hôtes approuvés et en-têtes

Mise en place suite à l'audit de sécurité de l'étape 7 (faille H1 : empoisonnement de l'en-tête `Host`).

### Défense en deux couches

1. **Nginx** (`docker/nginx/default.conf`) : un bloc `server { listen 80 default_server; server_name _; return 444; }` coupe la connexion pour tout `Host` inconnu. Le bloc applicatif n'accepte que `server_name localhost 127.0.0.1;`.
2. **Symfony** : `framework.trusted_hosts` lit la variable `SYMFONY_TRUSTED_HOSTS`, définie dans `.env` : `'^(localhost|127\.0\.0\.1)$'`. Un hôte non approuvé reçoit une réponse 400.

En préproduction, les hôtes se règlent dans `secrets.env` et `deploiement.env` ([vps-preprod.md](vps-preprod.md) § 4), jamais dans le dépôt.

### En-têtes de sécurité

- `docker/nginx/security-headers.conf` (monté dans `/etc/nginx/security-headers.conf`) : `X-Frame-Options: DENY`, `Content-Security-Policy: frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, avec `always`.
- **Politique de contenu (CSP)** : posée par Symfony (`config/packages/nelmio_security.yaml`), **en mode bloquant** (`enforce`) dans tous les environnements depuis l'étape 13 (ADR 0008 et 0009 § 2). Nonce par requête, `default-src 'none'`, `script-src` et `style-src` à `'self'` plus le nonce, `report-uri /csp-rapport`. Un `<script>` en ligne ou un `style=` non prévu est donc bloqué, aussi en dev : les violations apparaissent dans la console du navigateur et dans `var/log/csp.log`.
- En préproduction seulement, nginx ajoute `Strict-Transport-Security`, `Permissions-Policy`, `Cross-Origin-Opener-Policy` et `X-Robots-Tag` (voir [vps-preprod.md](vps-preprod.md)).

Ce fichier est inclus dans le bloc `server` **et** dans `location /uploads/products/` : un `add_header` déclaré dans un `location` annule ceux hérités du bloc parent. Tout nouveau `location` qui déclare des `add_header` doit réinclure ce fichier.

### Proxys de confiance

`TRUSTED_PROXIES` (`.env`) est **vide** en dev et en préproduction : aucun proxy HTTP ne se trouve devant Symfony (nginx parle FastCGI directement au client), donc l'IP cliente est `REMOTE_ADDR`. Ne renseigner cette variable que si un proxy est ajouté devant, avec ses seules adresses.

### Modifier la configuration nginx : piège du montage de fichier

`default.conf` est monté seul (`./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro`). `sed -i` écrit un nouveau fichier, qui remplace l'inode : le conteneur garde l'ancien, et un simple `restart` ne voit pas la modification. Après toute modification de ce fichier (ou de `security-headers.conf`), recréer le conteneur :

```bash
docker compose up -d --force-recreate nginx
docker compose exec nginx nginx -T | grep client_max_body_size
```

## Qualité du code

Deux outils de développement (dépendances `--dev`), à lancer dans le conteneur `php` :

```bash
docker compose exec php composer phpstan   # analyse statique (niveau 6, extensions Symfony et Doctrine)
docker compose exec php composer cs        # contrôle du style (PHP-CS-Fixer, sans rien modifier)
docker compose exec php composer cs-fix    # applique les corrections de style
```

- PHPStan : configuration dans `phpstan.dist.neon`. Il lit le conteneur de dev compilé (`var/cache/dev/App_KernelDevDebugContainer.xml`) : lancer `php bin/console cache:warmup` avant si nécessaire.
- PHP-CS-Fixer : règles `@Symfony` et `@Symfony:risky` dans `.php-cs-fixer.dist.php` ; cache dans `var/.php-cs-fixer.cache`.

## 7. Dépannage

**Arrêt brutal de la stack (code de sortie 255).** Une extinction de WSL ou du poste arrête les conteneurs brutalement. Relancer avec `docker compose up -d`, puis vérifier avec `docker compose ps` que `database` et `mailer` passent en `healthy`.

**`curl` renvoie `000`.** Le service n'écoute pas sur le port demandé. Vérifier dans l'ordre : `docker compose ps`, puis la liaison du port (`docker compose port nginx 80`, qui doit afficher `127.0.0.1:8000`). Depuis Windows, utiliser `curl.exe`.

```bash
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8000
```

**PowerShell 5.1 et `Invoke-WebRequest` sur une 404.** La page 404 de Symfony provoque une erreur « connexion interrompue » côté PowerShell alors que la réponse est bien servie. Utiliser `curl.exe -s -o NUL -w "%{http_code}" http://localhost:8000`.

**404 sur une fiche produit.** En dev, une 404 affiche la page d'exception Symfony : c'est normal pour un identifiant inexistant ou un produit inactif.

**Conflit de ports.** Choisir un autre port dans `.env.local` (par exemple `NGINX_PORT=8001`) et démarrer avec `docker compose --env-file .env.local up -d`.

**Fichiers appartenant à `root` ou erreurs de droits.** Vérifier `id -u` / `id -g` dans WSL et aligner `HOST_UID` / `HOST_GID` (section 4), puis reconstruire l'image.

**`Access denied for user 'app'@'%' to database 'app_test'`.** Le volume de la base a été créé avant le script d'init : appliquer le `GRANT` manuel de la section « Base de données de test », puis `doctrine:database:create --env=test --if-not-exists`.

**Base vide ou connexion refusée.** Vérifier que `database` est `healthy` (`docker compose ps`) et consulter `docker compose logs database`.

## Références

- `compose.yaml` : services de développement, ports, variables, volume `database_data`.
- `Dockerfile` (racine) : étapes `dev`, `prod`, `nginx-prod`.
- `docker/php/conf.d/dev.ini`, `docker/nginx/default.conf`, `docker/mariadb/init/`.
- [vps-preprod.md](vps-preprod.md) : préproduction, `compose.prod.yaml`, scripts d'exploitation.
- [ADR 0009](../architecture/decisions/0009-preproduction-sur-vps.md) : décision de préproduction.
