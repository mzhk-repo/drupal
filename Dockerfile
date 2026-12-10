FROM php:8.5-fpm-alpine AS php-build

# Alpine package versions follow the selected base image's security repository.
# hadolint ignore=DL3018,SC2086
RUN apk add --no-cache freetype gmp icu-libs libjpeg-turbo libpng libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS freetype-dev gmp-dev icu-dev libjpeg-turbo-dev libpng-dev libzip-dev
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j2 gd gmp intl pdo_mysql zip
RUN pecl install apcu-5.1.28 \
    && docker-php-ext-enable apcu \
    && apk del .build-deps


FROM php:8.5-fpm-alpine AS php-base

# Alpine runtime libraries follow the selected base image's security repository.
# hadolint ignore=DL3018
RUN apk add --no-cache fcgi freetype gmp icu-libs libjpeg-turbo libpng libzip
COPY --from=php-build /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-build /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

FROM composer:2.11 AS composer-bin
RUN mkdir -m 700 /tmp/composer-home \
    && COMPOSER_HOME=/tmp/composer-home composer self-update 2.11.4 --no-interaction

FROM php-base AS composer-deps
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts
COPY . ./
RUN composer dump-autoload --no-dev --optimize --no-interaction

FROM composer-deps AS composer-deps-dev
RUN composer install --no-interaction --no-progress --prefer-dist

FROM php-base AS php
WORKDIR /var/www/html
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-project.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-project.conf
COPY --from=composer-deps --chown=www-data:www-data /app/ /var/www/html/
COPY docker/drupal/settings.php /var/www/html/web/sites/default/settings.php
USER www-data

FROM php AS php-dev
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
COPY --from=composer-deps-dev --chown=www-data:www-data /app/ /var/www/html/
USER root
RUN echo 'opcache.validate_timestamps=1' > /usr/local/etc/php/conf.d/zzzz-dev.ini
USER www-data

FROM nginx/nginx-unprivileged:stable-alpine AS nginx
USER root
RUN apk upgrade --no-cache
USER 101
COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/nginx/templates/default.conf.template /etc/nginx/templates/default.conf.template
COPY --from=composer-deps /app/web/ /var/www/html/web/
ENV NGINX_ENVSUBST_FILTER=^NGX_
