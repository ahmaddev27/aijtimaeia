# syntax=docker/dockerfile:1.7
# Targets: prod (runtime image) and test (prod + dev dependencies + tests, used only by CI).

ARG PHP_VERSION=8.4

# ---- base: PHP-FPM with every required extension -------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine@sha256:c0e41e0c856bf97b2e749f40a804031ce938d0d496c4c7d91ad416d993172826 AS base
COPY --from=mlocati/php-extension-installer:2@sha256:584fcc217b94a10187367552f6571cd8680ee4bf22bd752f1087a7d55e35e7de /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql redis intl zip gd pcntl opcache
WORKDIR /var/www/html

# ---- vendor: production Composer dependencies, optimized autoloader ------------------------
FROM base AS vendor
COPY --from=composer:2@sha256:0049ce90b432795bf413a738b073963ada1a689e1a8708104684baafe94586ec /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY app ./app
COPY database ./database
RUN composer dump-autoload --no-dev --no-scripts --optimize --classmap-authoritative

# ---- assets: Vite build (Wayfinder needs PHP and the app to generate routes) ---------------
FROM base AS assets
RUN apk add --no-cache nodejs npm
COPY --from=vendor /var/www/html/vendor ./vendor
COPY artisan composer.json ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY routes ./routes
COPY lang ./lang
COPY public ./public
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY scripts ./scripts
COPY vite.config.ts pwa.config.ts tsconfig.json components.json ./
RUN mkdir -p storage/framework/views storage/framework/cache storage/framework/sessions bootstrap/cache
RUN APP_BUSINESS_TIMEZONE=UTC APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" php artisan wayfinder:generate --with-form \
    && APP_BUSINESS_TIMEZONE=UTC APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" npm run build

# ---- prod: small runtime image, non-root, no secrets ---------------------------------------
FROM base AS prod
# Backup toolchain (docs/DEPLOYMENT.md, section 7): bash for pipefail, the MySQL client for mysqldump, age and rclone.
# Versions are the Alpine release's; the image tag already pins them for a given build.
# mariadb-connector-c ships the client auth plugins (caching_sha2_password): without it the client cannot log in to MySQL 8.4.
RUN apk add --no-cache bash age rclone mariadb-client mariadb-connector-c     && test -f /usr/lib/mariadb/plugin/caching_sha2_password.so
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/php.ini "$PHP_INI_DIR/conf.d/90-app.ini"
COPY docker/php/opcache.ini "$PHP_INI_DIR/conf.d/91-opcache.ini"
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/php/zz-intake.conf /usr/local/etc/php-fpm.d/zz-intake.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod 0755 /usr/local/bin/entrypoint.sh

COPY --chown=www-data:www-data artisan composer.json composer.lock ./
COPY --chown=www-data:www-data app ./app
COPY --chown=www-data:www-data bootstrap ./bootstrap
COPY --chown=www-data:www-data config ./config
COPY --chown=www-data:www-data database/migrations ./database/migrations
COPY --chown=www-data:www-data lang ./lang
COPY --chown=www-data:www-data routes ./routes
COPY --chown=www-data:www-data storage ./storage
COPY --chown=www-data:www-data resources/views ./resources/views
COPY --chown=www-data:www-data resources/fonts ./resources/fonts
COPY --chown=www-data:www-data public ./public
COPY --from=vendor --chown=www-data:www-data /var/www/html/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /var/www/html/public/build ./public/build
# vite-plugin-pwa writes the service worker to public/sw.js (it must sit at the site root), not into public/build.
COPY --from=assets --chown=www-data:www-data /var/www/html/public/sw.js ./public/sw.js

# Package discovery only; config, route and view caches are built by the entrypoint.
RUN mkdir -p storage/logs storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
    && APP_BUSINESS_TIMEZONE=UTC APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

ENV FPM_MAX_CHILDREN=10 \
    FPM_INTAKE_CHILDREN=3
USER www-data
EXPOSE 9000 9001
ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]

# ---- test: prod + dev dependencies + tests (CI only, never deployed) -----------------------
FROM prod AS test
USER root
# The whole suite runs in one PHP process; the prod limit of 256M is for a web worker, not for it.
RUN echo 'memory_limit = 1G' > "$PHP_INI_DIR/conf.d/99-test.ini"
COPY --from=composer:2@sha256:0049ce90b432795bf413a738b073963ada1a689e1a8708104684baafe94586ec /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp/composer
RUN apk add --no-cache git && composer install --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY --chown=www-data:www-data resources/js/pages ./resources/js/pages
COPY --chown=www-data:www-data database/factories ./database/factories
COPY --chown=www-data:www-data database/seeders ./database/seeders
COPY --chown=www-data:www-data tests ./tests
COPY --chown=www-data:www-data scripts ./scripts
COPY --chown=www-data:www-data phpunit.xml pint.json phpstan.neon ./
# The framework looks for a .env at boot; the test image has none, which raised a PHP warning in every test file. Empty on purpose: phpunit.xml holds the test settings. The prod stage still ships no .env.
RUN touch .env && chown www-data:www-data .env
RUN composer dump-autoload --no-scripts --optimize \
    && APP_BUSINESS_TIMEZONE=UTC APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" php artisan package:discover --ansi \
    && chown -R www-data:www-data vendor bootstrap/cache storage
USER www-data
ENV COMPOSER_ALLOW_SUPERUSER=0
ENTRYPOINT []
CMD ["composer", "test"]
