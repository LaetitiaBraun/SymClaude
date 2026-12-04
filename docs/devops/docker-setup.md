# Stack Docker de développement

[Retour à l'accueil](../../README.md)

Cette page décrit la stack Docker de dev définie dans `compose.yaml` et `docker/`. Les commandes sont à lancer depuis WSL, dans le dossier du clone (par exemple `~/TP-WEB2026-Symfony-With-Claude`, nom suggéré en section 3).

## 1. Vue d'ensemble

Le projet Compose s'appelle `ecommerce-sandbox` (clé `name:` de `compose.yaml`). Cinq services :

| Service | Image | Rôle | Accès |
|---------|-------|------|-------|
| `nginx` | `nginx:1.27-alpine` | Serveur HTTP. Sert `public/` et les fichiers statiques, transmet les scripts PHP à `php` | `http://localhost:8000` |
| `php` | build local `docker/php/Dockerfile` (base `php:8.5-fpm`) | Runtime PHP-FPM (écoute sur `php:9000` dans le réseau Docker). Exécute Symfony, Composer, la console et PHPUnit | pas de port publié |
| `database` | `mariadb:11.4` | Base de données MariaDB, volume `database_data` | `127.0.0.1:3316` |
| `phpmyadmin` | `phpmyadmin:5` | Interface web de la base | `http://localhost:8080` |
| `mailer` | `axllent/mailpit:latest` | Capture des emails (SMTP interne) et interface web | `http://localhost:8025` |

**Séparation Nginx / PHP-FPM :** Nginx ne contient pas de PHP. Il transmet les requêtes du front contrôleur `index.php` au service `php` via FastCGI (`fastcgi_pass php:9000`). Le code du projet est monté dans les deux conteneurs : `nginx` en lecture seule (`./:/var/www/html:ro`), `php` en lecture-écriture (`./:/var/www/html`).

Ordre de démarrage (`depends_on`) : `php` attend `database` en état `healthy` ; `phpmyadmin` attend aussi `database` ; `nginx` attend `php`.

### Ports

| Variable | Port par défaut | Service | Remarque |
|----------|-----------------|---------|----------|
| `NGINX_PORT` | `8000` | `nginx` | Site Symfony. Lié à `127.0.0.1` |
| `PHPMYADMIN_PORT` | `8080` | `phpmyadmin` | Lié à `127.0.0.1` (connexion automatique, base sans mot de passe fort) |
| `MAILPIT_UI_PORT` | `8025` | `mailer` | Interface web Mailpit, liée à `127.0.0.1`. Le SMTP (1025) n'est joignable que depuis le réseau Docker (`mailer:1025`) |
| `DB_PORT` | `3316` | `database` | Lié à `127.0.0.1` uniquement. 3306 et 3307 sont occupés par des MySQL Windows |

**Tous les ports sont publiés sur `127.0.0.1` uniquement** (`"127.0.0.1:${NGINX_PORT:-8000}:80"`, etc.), et non sur `0.0.0.0`. Raison (audit de sécurité de l'étape 12, M2) : phpMyAdmin se connecte automatiquement à la base, et Mailpit affiche les emails de dev, dont les liens « mot de passe oublié » (par exemple celui de `admin@example.com`). Publiés sur toutes les interfaces, ils seraient lisibles par toute personne du même réseau local (Wi-Fi). Sous WSL2 avec Docker Desktop, `http://localhost:<port>` reste accessible depuis le navigateur Windows et depuis WSL.

> **Avertissement :** pour exposer volontairement un service sur le réseau (test depuis un téléphone, par exemple), remplacer `127.0.0.1:` par `0.0.0.0:` dans `compose.yaml` pour ce seul service, en connaissance de cause. Ne jamais le faire pour `phpmyadmin`, `mailer` ni `database` sur un réseau non maîtrisé, et annuler la modification ensuite. Le site, lui, n'accepte de toute façon que les hôtes `localhost` et `127.0.0.1` (voir plus bas).

## 2. Prérequis

- Windows 11 avec WSL2 et une distribution Ubuntu.
- Docker accessible depuis WSL (le poste de référence utilise Docker Desktop avec l'intégration WSL, à confirmer pour un autre poste). Vérifier avec `docker compose version` depuis WSL.
- Le projet doit être cloné dans le système de fichiers Linux (`/home/...`), **jamais** sous `/mnt/c/...` (performances et droits des fichiers).
- Depuis Windows, le dépôt est accessible via `\\wsl.localhost\Ubuntu\home\<utilisateur>\TP-WEB2026-Symfony-With-Claude`.

## 3. Premier démarrage

```bash
# 1. Cloner le dépôt dans WSL
cd ~
git clone <url-du-depot> TP-WEB2026-Symfony-With-Claude
cd ~/TP-WEB2026-Symfony-With-Claude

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
- `http://localhost:8000` : page « Welcome to Symfony » (404 attendu tant qu'aucune route n'existe) ;
- `http://localhost:8080` : phpMyAdmin ;
- `http://localhost:8025` : Mailpit.

> **Secret :** `APP_SECRET` ne doit jamais être committé. `.env.local` est ignoré par `.gitignore` (règle `.env.local`). Un `APP_SECRET` vide affaiblit les jetons CSRF, les URI signées et le `remember_me`. Pour vérifier qu'il est bien renseigné sans l'afficher : `grep -cE '^APP_SECRET=.+' .env.local` doit renvoyer `1`.

> **Important :** `.env.local` est ignoré par git. Sur un autre poste, il faut le recréer (étape 2) : le secret n'est pas récupérable depuis le dépôt.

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

Vérifier ses UID/GID WSL avec `id -u` et `id -g`. S'ils diffèrent de 1000, les déclarer dans `.env.local` (`HOST_UID=...`, `HOST_GID=...`) puis reconstruire l'image avec `--env-file .env.local`. Cela évite que des fichiers créés par le conteneur appartiennent à `root` ou à un autre utilisateur.

### Variables injectées dans le conteneur `php`

| Variable | Valeur par défaut dans `compose.yaml` |
|----------|---------------------------------------|
| `DATABASE_URL` | `mysql://${DB_USER}:${DB_PASSWORD}@database:3306/${DB_NAME}?serverVersion=11.4.0-MariaDB&charset=utf8mb4` |
| `MAILER_DSN` | `smtp://mailer:1025` |

Ces variables d'environnement ont priorité sur le `.env` de Symfony (Symfony lit `.env` et `.env.local` mais les variables réelles l'emportent). Le `DATABASE_URL` de `.env` (`database:3306`, utilisateur `app`) correspond donc aux valeurs injectées.

### Utilisateur du conteneur `php`

Le Dockerfile crée l'utilisateur `app` (UID/GID issus de `HOST_UID` / `HOST_GID`) et lance PHP-FPM sous cet utilisateur (`user = app` dans `www.conf`). Les commandes `docker compose exec php ...` s'exécutent donc sous `app`.

### Configuration PHP et Nginx

- `docker/php/conf.d/dev.ini` est monté en `zz-dev.ini` : `memory_limit = 512M`, `upload_max_filesize = 5M`, `post_max_size = 8M`, `date.timezone = Europe/Paris`, `display_errors = On`, `error_reporting = E_ALL`, OPcache avec `validate_timestamps = 1` et `revalidate_freq = 0` (modifications du code prises en compte sans redémarrage).
- Le Dockerfile installe les extensions `intl`, `pdo_mysql`, `zip`, `gd` (avec freetype, jpeg, webp), ainsi que `git`, `unzip` et Composer 2. Aucun Node.js : le front passe par AssetMapper.
- Limites d'envoi (alignées sur la contrainte d'image du back-office, ADR 0007) : PHP `upload_max_filesize = 5M` et `post_max_size = 8M` (`dev.ini`), nginx `client_max_body_size 8m`. Une image produit est refusée au-delà de 4 Mo par `Assert\Image`, avant d'atteindre ces limites.
- `docker/nginx/default.conf` : racine `public/`, `client_max_body_size 8m`, bloc dédié `/uploads/products/`, front contrôleur `index.php` transmis à `php:9000`, tout autre fichier `.php` renvoie 404.

### Volume de données

`database_data` persiste les données MariaDB (`/var/lib/mysql`). Le volume est préfixé par le nom du projet (`ecommerce-sandbox_database_data`, convention Compose).

> **Attention :** `docker compose down -v` supprime le volume `database_data` et **efface toute la base** (les migrations et fixtures sont à rejouer). Utiliser `docker compose stop` ou `docker compose down` (sans `-v`) pour arrêter la stack sans perte.

### Base de données de test

En environnement `test`, Doctrine ajoute le suffixe `_test` au nom de la base (`dbname_suffix` dans `config/packages/doctrine.yaml`, avec en plus le jeton `TEST_TOKEN` de ParaTest s'il existe). Avec `DB_NAME=app`, les tests utilisent donc `app_test` (ou `app_test1`, `app_test2`... en parallèle). La base de dev `app` n'est jamais touchée par les tests.

L'utilisateur applicatif n'a, par défaut, de droits que sur `app`. Le script `docker/mariadb/init/01-test-database.sh`, monté en lecture seule dans `/docker-entrypoint-initdb.d/`, lui accorde `ALL PRIVILEGES` sur le motif `<DB_NAME>\_test%`. C'est un `.sh` (et non un `.sql`) pour lire `MARIADB_DATABASE` et `MARIADB_USER`, donc suivre `DB_NAME` et `DB_USER`. Il est rejouable sans effet de bord.

**Les scripts d'init ne s'exécutent que sur un volume vierge.** Sur un volume existant, appliquer le même droit une fois, sans rien supprimer :

```bash
docker compose exec database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "GRANT ALL PRIVILEGES ON \`app\_test%\`.* TO '"'"'app'"'"'@'"'"'%'"'"'; FLUSH PRIVILEGES;"'
```

(adapter `app` si `DB_NAME` / `DB_USER` ont été surchargés). Le mot de passe root est lu dans l'environnement du conteneur, jamais écrit dans une commande.

Création et préparation de la base de test :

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

# Tests
docker compose exec php php bin/phpunit
```

Couverture de tests (extension `pcov`, installée dans l'image de développement seulement ; `pcov.enabled=0` par défaut pour ne pas ralentir le dev, activation à la demande ; configuration dans `docker/php/conf.d/pcov.ini`, limitée à `src/`) :

```bash
# Résumé dans le terminal
docker compose exec php php -d pcov.enabled=1 bin/phpunit --coverage-text --only-summary-for-coverage-text
# Rapport HTML (ouvrir var/coverage/index.html ; var/ est ignoré par git)
docker compose exec php php -d pcov.enabled=1 bin/phpunit --coverage-html var/coverage
```

Mesure de référence (4 décembre 2026, `tests/Unit` seuls) : classes 10,25 %, méthodes 28,44 %, lignes 40,42 %. Une image de production devra se passer de pcov.

Statut et journaux :

```bash
docker compose ps
docker compose logs -f nginx php
docker compose logs --tail=100 database
```

Rapports de violation de la CSP (dev, canal Monolog `csp`, ADR 0008) : fichier `var/log/csp.log` dans le conteneur `php`, ignoré par git.

```bash
docker compose exec php tail -n 20 var/log/csp.log
```

Arrêt et redémarrage :

```bash
docker compose stop              # arrêt propre, conteneurs conservés, données intactes
docker compose start             # relance les conteneurs arrêtés
docker compose up -d             # démarre la stack (après un redémarrage du poste, par exemple)
```

Reconstruction de l'image `php` (après modification de `docker/php/Dockerfile` ou des `build args`) :

```bash
docker compose up -d --build php
docker compose build --no-cache php    # reconstruction complète si nécessaire
```

Ouvrir un shell dans le conteneur `php` :

```bash
docker compose exec php bash
```

## 6. Uploads et médias

| Dossier | Origine | Servi par | Versionné |
|---------|---------|-----------|-----------|
| `public/uploads/products/` | VichUploaderBundle (`upload_destination`, `uri_prefix: /uploads/products`) | Nginx, bloc dédié `location /uploads/products/` (cache 7 jours) | Seul `.gitkeep` est versionné ; les images sont ignorées |
| `public/media/cache/` | LiipImagineBundle (`web_root: public`, `cache_prefix: media/cache`) | Nginx, règle générique `try_files $uri` : le fichier est servi directement s'il existe | Ignoré (`/public/media/`) |

En base, seul le nom du fichier est stocké (`imageFilename`, `VARCHAR(255)`), jamais le binaire. Les fichiers n'étant pas versionnés, le dépôt ne contient pas d'images de démo (à prévoir à l'étape 5 de `PLAN.md`).

## Sécurité HTTP : hôtes approuvés et en-têtes

Mise en place suite à l'audit de sécurité de l'étape 7 (faille H1 : empoisonnement de l'en-tête `Host`, qui permettait de faire pointer un lien d'email de réinitialisation vers un domaine d'attaquant).

### Défense en deux couches

1. **Nginx** (`docker/nginx/default.conf`) : un premier bloc `server { listen 80 default_server; server_name _; return 444; }` coupe la connexion (aucune réponse) pour tout `Host` inconnu. Le bloc applicatif n'accepte que `server_name localhost 127.0.0.1;`. Nginx compare le nom sans le port : `localhost:8000` correspond à `localhost`.
2. **Symfony** : `framework.trusted_hosts` (`config/packages/framework.yaml`) lit la variable `SYMFONY_TRUSTED_HOSTS`, définie dans `.env` : `'^(localhost|127\.0\.0\.1)$'`. Un hôte non approuvé reçoit une réponse 400. La variable est une seule expression régulière (alternatives avec `|`). `compose.yaml` ne définit pas cette variable : la valeur de `.env` s'applique, y compris en environnement `test` (le client de test utilise `localhost`).

### Ajouter un domaine en préproduction

1. Ajouter le domaine à `server_name` dans `docker/nginx/default.conf` (ou dans la configuration Nginx du VPS), par exemple `server_name preprod.example.com;`.
2. Définir `SYMFONY_TRUSTED_HOSTS='^preprod\.example\.com$'` dans l'environnement du serveur (variable d'environnement ou `.env.local` du VPS, jamais commité).
3. Recharger Nginx et vider le cache Symfony.

### En-têtes de sécurité

`docker/nginx/security-headers.conf` (monté dans `/etc/nginx/security-headers.conf`) contient, avec `always` : `X-Frame-Options: DENY`, `Content-Security-Policy: frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`.

La politique de contenu complète n'est pas dans nginx : elle est posée par Symfony (`config/packages/nelmio_security.yaml`), en `Content-Security-Policy-Report-Only`, avec un nonce par requête (ADR 0008). Elle ne bloque rien en dev : les violations sont journalisées dans `var/log/csp.log` (voir §5). Le passage en bloquant est prévu à l'étape 13.

### Proxys de confiance

`TRUSTED_PROXIES` (`.env`) indique à Symfony quels proxys peuvent fournir les en-têtes `X-Forwarded-*` (IP cliente, schéma). Vide en dev : aucun proxy de confiance, l'IP cliente est `REMOTE_ADDR`. Préproduction : à renseigner selon l'architecture du VPS (étape 13), par exemple `127.0.0.1` si un reverse proxy local transmet les requêtes, sans jamais accepter des en-têtes d'une source non maîtrisée. Comme `SYMFONY_TRUSTED_HOSTS`, cette valeur se définit dans l'environnement du serveur, pas dans le dépôt.

Ce fichier est inclus dans le bloc `server` **et** dans `location /uploads/products/` : un `add_header` déclaré dans un `location` annule ceux hérités du bloc parent. Le `include` évite de dupliquer les quatre lignes ; tout nouveau `location` qui déclare des `add_header` (ou `expires`) doit le réinclure. `server_tokens off;` masque la version de Nginx, et `expose_php = Off` (`docker/php/conf.d/dev.ini`) supprime `X-Powered-By`.

Après modification de `dev.ini` (fichier monté) : `docker compose up -d --force-recreate php` (un éditeur qui remplace le fichier change son inode et le montage devient obsolète ; un simple `restart` échoue alors).

## Qualité du code

Deux outils de développement (dépendances `--dev`), à lancer dans le conteneur `php` :

```bash
docker compose exec php composer phpstan   # analyse statique (niveau 6, extensions Symfony, Doctrine, PHPUnit)
docker compose exec php composer cs        # contrôle du style (PHP-CS-Fixer, sans rien modifier)
docker compose exec php composer cs-fix    # applique les corrections de style
```

- PHPStan : configuration dans `phpstan.dist.neon` (conteneur de dev compilé `var/cache/dev/App_KernelDevDebugContainer.xml`, qui doit exister : lancer une fois `php bin/console cache:warmup`, et chargeur Doctrine `tests/object-manager.php`) ; cache dans `var/cache/phpstan`.
- PHP-CS-Fixer : règles `@Symfony` et `@Symfony:risky` dans `.php-cs-fixer.dist.php` ; `config/reference.php` et `config/bundles.php` sont exclus ; cache dans `var/.php-cs-fixer.cache`.

## 7. Dépannage

**Arrêt brutal de la stack (code de sortie 255).** Une extinction de WSL ou du poste arrête les conteneurs brutalement (code 255 constaté). Relancer avec `docker compose up -d` depuis WSL, puis vérifier avec `docker compose ps` que `database` et `mailer` passent en `healthy`.

**`curl` depuis WSL renvoie `000`.** Un code `000` signifie que la connexion n'a pas abouti : le service n'écoute pas sur le port demandé. Le 2026-12-04, `curl` depuis WSL a obtenu `200` sur `http://localhost:8000` ; le constat d'un `000` systématique sur les ports publiés n'a pas été reproduit ce jour-là. En cas de `000`, vérifier dans l'ordre : `docker compose ps` (conteneur `nginx` démarré, `database` et `mailer` en `healthy`), puis la liaison du port (`docker compose port nginx 80`, qui doit afficher `127.0.0.1:8000`). Pour tester depuis Windows, utiliser `curl.exe` (voir ci-dessous).

```bash
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8000
```

**PowerShell 5.1 et `Invoke-WebRequest` sur la page 404.** `Invoke-WebRequest` signale « La connexion a été interrompue de manière inattendue » sur la page 404 de Symfony, alors que les journaux Nginx montrent la réponse bien servie (constaté le 2026-12-02). Utiliser `curl.exe -s -o NUL -w "%{http_code}" http://localhost:8000` à la place (404 attendu).

**404 « Welcome to Symfony » sur `http://localhost:8000`.** Comportement normal tant qu'aucune route n'est définie : la stack fonctionne.

**Conflit de ports.** Si un port est déjà utilisé, Compose échoue au démarrage. Choisir un autre port dans `.env.local` (par exemple `NGINX_PORT=8001`) et démarrer avec `docker compose --env-file .env.local up -d`. Pour la base, 3306 et 3307 sont déjà pris sur le poste de référence : le port par défaut est 3316.

**Fichiers appartenant à `root` ou erreurs de droits.** Vérifier `id -u` / `id -g` dans WSL et aligner `HOST_UID` / `HOST_GID` (section 4), puis reconstruire l'image.

**Modifier `docker/nginx/default.conf` avec `sed -i` : piège du montage de fichier.** `default.conf` est monté seul (`./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro`). `sed -i` écrit un nouveau fichier, qui remplace l'inode : le conteneur garde l'ancien, et un simple `restart` ne voit pas la modification. Après toute modification de ce fichier (ou de `security-headers.conf`), recréer le conteneur :

```bash
docker compose up -d --force-recreate nginx
```

Vérifier ensuite que la configuration chargée est la bonne : `docker compose exec nginx nginx -T | grep client_max_body_size`.

**`Access denied for user 'app'@'%' to database 'app_test'`.** L'utilisateur applicatif n'a pas de droits sur les bases de test (volume créé avant l'ajout de `docker/mariadb/init/01-test-database.sh`, qui ne s'exécute que sur un volume vierge). Appliquer le `GRANT` manuel décrit dans « Base de données de test » (section 4), puis créer la base avec `doctrine:database:create --env=test --if-not-exists`.

**Base vide ou connexion refusée.** Vérifier que `database` est `healthy` (`docker compose ps`) et consulter `docker compose logs database`. Le healthcheck utilise `healthcheck.sh --connect --innodb_initialized`.

## Références

- `compose.yaml` : services, ports, variables, volume `database_data`.
- `docker/php/Dockerfile`, `docker/php/conf.d/dev.ini`, `docker/nginx/default.conf`.
- `CLAUDE.md` §2 et §3 ; `PLAN.md`, étape 1.
