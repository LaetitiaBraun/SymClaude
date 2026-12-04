# Image PHP-FPM de développement (aucun Node.js : le front passe par AssetMapper).
FROM php:8.5-fpm

ARG UID=1000
ARG GID=1000

# opcache est intégré à PHP 8.5 (plus d'installation séparée)
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql zip gd \
    && rm -rf /var/lib/apt/lists/*

# pcov : mesure de couverture de tests. RESERVE AU DEV : cette image n'a pas d'étape `prod`;
# si une étape `prod` est créée un jour, ne pas y installer pcov.
RUN pecl install pcov && docker-php-ext-enable pcov

# Composer depuis l'image officielle
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Utilisateur aligné sur l'UID/GID de l'hôte (évite les fichiers root dans le dépôt)
RUN (getent group ${GID} || groupadd -g ${GID} app) \
    && useradd -m -u ${UID} -g ${GID} -s /bin/bash app \
    && sed -i 's/^user = .*/user = app/; s/^group = .*/group = app/' /usr/local/etc/php-fpm.d/www.conf

ENV COMPOSER_HOME=/home/app/.composer
USER app
WORKDIR /var/www/html
