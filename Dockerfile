FROM php:8.5-fpm-alpine3.24 AS php-build

# Alpine package versions follow the selected base image's security repository.
# hadolint ignore=DL3018,SC2086
RUN apk upgrade --no-cache \
    && apk add --no-cache freetype gmp icu-libs libjpeg-turbo libpng libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS freetype-dev gmp-dev icu-dev libjpeg-turbo-dev libpng-dev libzip-dev
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j2 gd gmp intl pdo_mysql zip
RUN pecl install apcu-5.1.28 \
    && docker-php-ext-enable apcu \
    && apk del .build-deps


FROM php:8.5-fpm-alpine3.24 AS php-base

# Alpine runtime libraries follow the selected base image's security repository.
# hadolint ignore=DL3018
RUN apk upgrade --no-cache \
    && apk add --no-cache fcgi freetype gmp icu-libs libjpeg-turbo libpng libzip
COPY --from=php-build /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-build /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

FROM composer:2.11 AS composer-bin
RUN mkdir -m 700 /tmp/composer-home \
    && COMPOSER_HOME=/tmp/composer-home composer self-update 2.11.4 --no-interaction

FROM node:26.15.0-bookworm-slim@sha256:da84d761a68a1237f1305159c7230fb84b9b8f9c1ad14b59be8042c853902a40 AS frontend-build
WORKDIR /theme
COPY web/themes/custom/university_theme/package.json web/themes/custom/university_theme/package-lock.json ./
RUN npm ci
COPY web/themes/custom/university_theme/ ./
RUN npm run build

FROM php-base AS composer-deps
SHELL ["/bin/ash", "-eo", "pipefail", "-c"]
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
COPY --from=composer-bin /usr/bin/patch /usr/local/bin/patch
WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts
COPY . ./
COPY --from=frontend-build /theme/build/ /app/web/themes/custom/university_theme/build/
RUN composer dump-autoload --no-dev --optimize --no-interaction
# Apply after the project copy so later build steps cannot replace the patch.
COPY patches/drupal/ckeditor5-empty-disabled-plugins.patch /tmp/ckeditor5.patch
COPY patches/drupal/canvas-translate-save-queue.patch /tmp/canvas-translate.patch
COPY patches/drupal/canvas-translate-ai-link.patch /tmp/canvas-translate-ai-link.patch
COPY patches/drupal/canvas-translate-index.global.js /tmp/canvas-translate-index.global.js
RUN test "$(php -r 'require "vendor/autoload.php"; echo Composer\InstalledVersions::getPrettyVersion("drupal/core");')" = '11.4.14' \
    && echo '890bfab03071367cdd81a0333e3c3e0b0aa55dba7238f057eec17fd576d9d878  /tmp/ckeditor5.patch' | sha256sum -c - \
    && echo '6bf19f9dd98044cb141f04d9e5519c19dbbf30e987aab871ab338eb3c53acfa4  web/core/modules/ckeditor5/src/Plugin/Validation/Constraint/StyleSensibleElementConstraintValidator.php' | sha256sum -c - \
    && echo 'c9fb66a82abaeaac21320145d9253c745ee2c01f9c2558f4842495d65c534744  web/core/modules/ckeditor5/src/Plugin/Validation/Constraint/SourceEditingRedundantTagsConstraintValidator.php' | sha256sum -c - \
    && patch --batch --forward --fuzz=0 -p1 < /tmp/ckeditor5.patch \
    && echo '2b5a859e44eaf10a5cd913cd13624ebc6238063fd5c6e29a031a2d2143a93978  web/core/modules/ckeditor5/src/Plugin/Validation/Constraint/StyleSensibleElementConstraintValidator.php' | sha256sum -c - \
    && echo 'f71eebbed06b15e0b9741b500f9117689ea08be2dfdeeaa722d372fbb627b503  web/core/modules/ckeditor5/src/Plugin/Validation/Constraint/SourceEditingRedundantTagsConstraintValidator.php' | sha256sum -c - \
    && test "$(php -r 'require "vendor/autoload.php"; echo Composer\InstalledVersions::getPrettyVersion("drupal/canvas_translate");')" = '1.0.0-beta1' \
    && echo 'e96b5a9e6858c1ef4fb7a56d28d17104f19d26d2398b0b70703663098cfe134a  /tmp/canvas-translate.patch' | sha256sum -c - \
    && patch --batch --forward --fuzz=0 -p1 < /tmp/canvas-translate.patch \
    && echo '364bf02a41033a292fa4ba7daaace4b439771bce7307933f1217d90087d995c4  /tmp/canvas-translate-ai-link.patch' | sha256sum -c - \
    && patch --batch --forward --fuzz=0 -p1 < /tmp/canvas-translate-ai-link.patch \
    && echo '46d4719b83a0db2956e1824391b092b0c670346fd19d15b16488038b93248b93  /tmp/canvas-translate-index.global.js' | sha256sum -c - \
    && install -m 0644 /tmp/canvas-translate-index.global.js web/modules/contrib/canvas_translate/extension/dist/index.global.js

FROM composer-deps AS composer-deps-dev
SHELL ["/bin/ash", "-eo", "pipefail", "-c"]
RUN composer install --no-interaction --no-progress --prefer-dist
RUN echo '2b5a859e44eaf10a5cd913cd13624ebc6238063fd5c6e29a031a2d2143a93978  web/core/modules/ckeditor5/src/Plugin/Validation/Constraint/StyleSensibleElementConstraintValidator.php' | sha256sum -c - \
    && echo 'f71eebbed06b15e0b9741b500f9117689ea08be2dfdeeaa722d372fbb627b503  web/core/modules/ckeditor5/src/Plugin/Validation/Constraint/SourceEditingRedundantTagsConstraintValidator.php' | sha256sum -c -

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
COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY --chmod=755 docker/nginx/19-indexing.envsh /docker-entrypoint.d/19-indexing.envsh
RUN chmod 755 /docker-entrypoint.d/19-indexing.envsh
COPY docker/nginx/templates/default.conf.template /etc/nginx/templates/default.conf.template
COPY --from=composer-deps /app/web/ /var/www/html/web/
ENV NGINX_ENVSUBST_FILTER=^NGX_
USER 101
