# NEXORA API image: PHP 8.4 FPM. One image runs the API (php-fpm), Horizon and the scheduler;
# only the command differs (see infra/docker-compose.yml). No browser in this image: PDFs are
# rendered by the isolated render worker (D-036).
FROM composer:2 AS vendor
WORKDIR /app
COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

FROM php:8.4-fpm-bookworm AS base
RUN apt-get update \
 && apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev unzip default-mysql-client \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql intl bcmath zip pcntl opcache gd \
 && pecl install redis \
 && docker-php-ext-enable redis \
 && apt-get purge -y --auto-remove libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
 && rm -rf /var/lib/apt/lists/* /tmp/pear
COPY infra/docker/php/php.ini /usr/local/etc/php/conf.d/zz-nexora.ini
WORKDIR /var/www/api

FROM base AS app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=vendor /app/vendor ./vendor
COPY api/ ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && chown -R www-data:www-data storage bootstrap/cache \
 && rm /usr/bin/composer
USER www-data
EXPOSE 9000
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD php artisan nexora:health > /dev/null || exit 1
CMD ["php-fpm"]
