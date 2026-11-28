FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs

FROM dunglas/frankenphp:1-php8.3 AS app
RUN install-php-extensions pdo_mysql intl opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY docker/Caddyfile /etc/frankenphp/Caddyfile

ENV APP_ENV=prod APP_DEBUG=0
WORKDIR /app
COPY --from=vendor /app/vendor ./vendor
COPY --from=vendor /usr/bin/composer /usr/bin/composer
COPY . .

RUN composer dump-autoload --classmap-authoritative --no-dev --no-scripts --no-interaction \
    && APP_SECRET=build API_TOKEN=build \
       DATABASE_URL="mysql://u:p@127.0.0.1:3306/db?serverVersion=mariadb-11.4.13&charset=utf8mb4" \
       php bin/console cache:warmup --no-debug \
    && php bin/console assets:install public --no-debug \
    && rm /usr/bin/composer \
    && setcap -r /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R www-data:www-data /app/var /data /config

USER www-data
EXPOSE 8080
