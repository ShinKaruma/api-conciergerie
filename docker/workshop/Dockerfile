
FROM php:8.3-fpm-bookworm

# Dépendances système et extensions PHP
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    openssl \
    libicu-dev \
    libpq-dev \
    libonig-dev \
    && docker-php-ext-install -j"$(nproc)" \
        intl \
        mbstring \
        pdo_pgsql \
        opcache \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Composer 2.10.3
COPY --from=composer:2.10.3 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Keep compiled Symfony containers and Doctrine proxies with this container.
# The shared var volume still holds cache pools, logs and rate-limit locks.
ENV APP_BUILD_DIR=/var/lib/concierway/symfony

# Installation des dépendances
COPY composer.json composer.lock symfony.lock ./

RUN COMPOSER_ALLOW_SUPERUSER=1 composer install \
    --no-interaction \
    --prefer-dist \
    --no-progress \
    --no-scripts

# Intégration du code Symfony dans l'image
COPY . .

# Préparation des répertoires persistants
RUN touch .env \
    && mkdir -p var/cache var/log var/lock config/jwt "$APP_BUILD_DIR" \
    && chown -R www-data:www-data var config/jwt "$APP_BUILD_DIR"

# Configuration PHP de développement
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
    && echo "memory_limit=512M" > "$PHP_INI_DIR/conf.d/workshop.ini" \
    && echo "opcache.enable=1" >> "$PHP_INI_DIR/conf.d/workshop.ini" \
    && echo "opcache.validate_timestamps=1" >> "$PHP_INI_DIR/conf.d/workshop.ini"

USER www-data

# Compile the production container and generate Doctrine proxies with build-only settings.
RUN APP_ENV=prod APP_DEBUG=0 APP_SECRET=build-validation \
    DEFAULT_URI=http://localhost CORS_ALLOW_ORIGIN='^http://localhost$' \
    DATABASE_URL='postgresql://build@127.0.0.1:5432/build?serverVersion=16' \
    php bin/console --env=prod cache:warmup \
    && rm -rf "$APP_BUILD_DIR/prod" /var/www/html/var/cache/prod

EXPOSE 9000

CMD ["php-fpm"]
