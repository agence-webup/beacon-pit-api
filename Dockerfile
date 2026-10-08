# Production image: the web app (FrankenPHP = Caddy + PHP, terminates TLS), the display WebSocket server and the
# scheduler all run from it with a different command (see compose.prod.yaml). Development uses Sail instead.
FROM dunglas/frankenphp:1-php8.5

RUN install-php-extensions pdo_mysql redis gd intl bcmath pcntl zip opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APP_ENV=production

WORKDIR /app

# Dependencies first, so a code change does not reinstall them.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .

# The scripts boot the app: give them a throw-away key, the real one comes from the environment at run time.
RUN composer install --no-dev --optimize-autoloader --no-interaction \
    && APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= php artisan filament:assets \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && rm -f /usr/bin/composer \
    # Caddy's certificates and config live in named volumes: they inherit the owner of these folders on first use.
    && mkdir -p /data/caddy /config/caddy \
    && chown -R www-data:www-data /data /config

COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-beaconpit.ini

USER www-data
EXPOSE 80 443 8080
