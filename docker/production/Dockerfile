
FROM php:8.3-fpm-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    openssl \
    libicu-dev \
    libpq-dev \
    libonig-dev \
    && docker-php-ext-install -j2 \
        intl \
        mbstring \
        pdo_pgsql \
        opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.10.3 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    APP_BUILD_DIR=/var/lib/concierway/symfony

COPY composer.json composer.lock symfony.lock ./

RUN COMPOSER_ALLOW_SUPERUSER=1 composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-progress \
    --no-scripts \
    --no-autoloader

COPY . .

RUN COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload \
    --no-dev \
    --optimize \
    --no-scripts

RUN touch .env \
    && mkdir -p var/cache var/log var/lock config/jwt "$APP_BUILD_DIR" \
    && chown -R www-data:www-data var config/jwt "$APP_BUILD_DIR"

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/production/php.ini /usr/local/etc/php/conf.d/99-production.ini

COPY docker/production/php-fpm.conf /usr/local/etc/php-fpm.d/zz-production.conf

COPY --chmod=755 docker/production/entrypoint.sh /usr/local/bin/concierway-entrypoint

USER www-data

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/concierway-entrypoint"]

CMD ["php-fpm"]
